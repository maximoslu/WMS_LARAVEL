<?php

namespace App\Services\Integrations;

use App\Http\Middleware\IntegrationLabEnabled;
use App\Models\IntegrationConnection;
use App\Models\IntegrationOperation;
use App\Services\MerchandiseRequests\MerchandiseRequestCreationService;
use App\Support\Stock\StockLinePayloadResolver;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class IntegrationQueue
{
    private const RETRY_DELAYS = [30, 120];

    private const REQUEST_ERRORS = [
        IntegrationOperation::RECEIPT_NOTICE => 'invalid_receipt_notice',
        IntegrationOperation::RETURN_REQUEST => 'invalid_return_request',
    ];

    public function __construct(
        private readonly MerchandiseRequestCreationService $orders,
        private readonly StockLinePayloadResolver $lineResolver,
        private readonly IntegrationEvents $events,
        private readonly SimulatedConnector $simulator,
        private readonly ShopOrderChanges $shopOrders,
        private readonly SimulatedCarrier $carrier,
        private readonly IntegrationDomainRequests $domainRequests,
    ) {}

    public function enqueue(IntegrationConnection $connection, string $kind, string $key, string $externalId, array $payload): IntegrationOperation
    {
        abort_unless(IntegrationLabEnabled::enabled(), 404);

        return DB::transaction(function () use ($connection, $kind, $key, $externalId, $payload): IntegrationOperation {
            $connection = IntegrationConnection::query()->lockForUpdate()->findOrFail($connection->id);
            abort_unless($connection->isUsable(), 401);
            abort_unless($connection->permits(IntegrationOperation::SCOPES[$kind]), 403);

            $fingerprint = hash('sha256', json_encode([$externalId, $payload], JSON_THROW_ON_ERROR));
            $matches = $connection->operations()->where('kind', $kind)->where(function ($query) use ($key, $externalId): void {
                $query->where('request_key', $key)->orWhere('external_id', $externalId);
            })->lockForUpdate()->get();
            if ($matches->isNotEmpty()) {
                abort_unless($matches->count() === 1 && $matches->first()->request_key === $key && hash_equals($matches->first()->fingerprint, $fingerprint),
                    409, 'El identificador ya corresponde a otra solicitud.');

                return $matches->first();
            }

            return $connection->operations()->create([
                'kind' => $kind,
                'request_key' => $key,
                'external_id' => $externalId,
                'payload' => $payload,
                'fingerprint' => $fingerprint,
                'status' => IntegrationOperation::PENDING,
                'available_at' => now(),
            ]);
        }, 3);
    }

    public function work(int $limit, ?int $connectionId = null): int
    {
        abort_unless(IntegrationLabEnabled::enabled(), 404);
        $ids = IntegrationOperation::query()->where('status', IntegrationOperation::PENDING)
            ->when($connectionId !== null, fn ($query) => $query->where('connection_id', $connectionId))
            ->where('available_at', '<=', now())->orderBy('available_at')->orderBy('id')->limit($limit)->pluck('id');

        return $ids->sum(fn (int $id): int => (int) $this->process($id));
    }

    public function retry(IntegrationOperation $operation): bool
    {
        return DB::transaction(function () use ($operation): bool {
            $connection = IntegrationConnection::query()->lockForUpdate()->findOrFail($operation->connection_id);
            $operation = $connection->operations()->lockForUpdate()->findOrFail($operation->id);
            if (! $connection->isUsable() || $operation->status !== IntegrationOperation::FAILED
                || $operation->manual_retry || ! in_array($operation->last_error, ['connector_timeout', 'temporary_error'], true)) {
                return false;
            }

            $operation->update(['status' => IntegrationOperation::PENDING, 'available_at' => now(), 'manual_retry' => true]);

            return true;
        }, 3);
    }

    private function process(int $id): bool
    {
        $connectionId = IntegrationOperation::query()->whereKey($id)->value('connection_id');

        return DB::transaction(function () use ($id, $connectionId): bool {
            $connection = IntegrationConnection::query()->lockForUpdate()->findOrFail($connectionId);
            $operation = $connection->operations()->lockForUpdate()->findOrFail($id);
            if ($operation->status !== IntegrationOperation::PENDING || $operation->available_at->isFuture()) {
                return false;
            }

            $operation->setRelation('connection', $connection);
            $operation->attempts++;
            try {
                [$result, $error] = DB::transaction(fn (): array => $this->execute($operation));
            } catch (ValidationException) {
                [$result, $error] = [null, self::REQUEST_ERRORS[$operation->kind] ?? 'invalid_order_lines'];
            } catch (HttpExceptionInterface $exception) {
                if (! isset(self::REQUEST_ERRORS[$operation->kind]) || ! in_array($exception->getStatusCode(), [403, 404, 409], true)) {
                    throw $exception;
                }
                [$result, $error] = [null, $exception->getStatusCode() === 409
                    ? self::REQUEST_ERRORS[$operation->kind] : 'scope_unavailable'];
            } catch (QueryException $exception) {
                if (in_array((string) $exception->getCode(), ['40001', '40P01'], true)
                    || in_array($exception->errorInfo[1] ?? null, [1205, 1213], true)) {
                    throw $exception;
                }
                Log::warning('Integration operation database error', ['operation_id' => $operation->id, 'state' => $exception->getCode()]);
                [$result, $error] = [null, 'temporary_error'];
            }

            $delay = in_array($error, ['temporary_error', 'connector_timeout'], true)
                ? (self::RETRY_DELAYS[$operation->attempts - 1] ?? null)
                : null;
            $operation->fill([
                'status' => $error === null ? IntegrationOperation::SUCCEEDED : ($delay === null ? IntegrationOperation::FAILED : IntegrationOperation::PENDING),
                'result' => $result,
                'last_error' => $error,
                'available_at' => now()->addSeconds($delay ?? 0),
                'history' => [...($operation->history ?? []), ['at' => now()->toISOString(), 'error' => $error]],
            ])->save();

            return true;
        }, 3);
    }

    private function execute(IntegrationOperation $operation): array
    {
        $connection = $operation->connection;
        if (! $connection->isUsable() || ! $connection->permits(IntegrationOperation::SCOPES[$operation->kind])) {
            return [null, 'connection_unavailable'];
        }

        $shopOperation = in_array($operation->kind, [IntegrationOperation::SHOP_CHANGE, IntegrationOperation::SHOP_CANCEL], true)
            || ($operation->payload['channel'] ?? null) === 'shop_lab';
        if ($shopOperation && ($connection->provider !== 'shop_lab' || ! $connection->permits('shop.manage'))) {
            return [null, 'connection_unavailable'];
        }

        if ($operation->kind === IntegrationOperation::WEBHOOK
            && $connection->simulate_failure && $operation->attempts === 1) {
            return [null, 'connector_timeout'];
        }

        return match ($operation->kind) {
            IntegrationOperation::SHOP_CHANGE, IntegrationOperation::SHOP_CANCEL => $this->shopOrders->execute($operation, $this->resolveLines(...)),
            IntegrationOperation::ORDER => [$this->createOrder($operation), null],
            IntegrationOperation::RECEIPT_NOTICE => [$this->domainRequests->receive($operation), null],
            IntegrationOperation::RETURN_REQUEST => [$this->domainRequests->requestReturn($operation), null],
            IntegrationOperation::WEBHOOK => $this->deliverEvent($operation),
            IntegrationOperation::LABEL, IntegrationOperation::LABEL_CANCEL, IntegrationOperation::RETURN_LABEL => $this->carrier->execute($operation),
        };
    }

    private function createOrder(IntegrationOperation $operation): array
    {
        $connection = $operation->connection;
        $lines = $this->resolveLines($connection->client_id, $operation->payload['lines']);

        $order = $this->orders->create(
            $connection->client_id, $connection->actor, $operation->payload, $lines,
            auditSource: 'integration',
            auditContext: ['integration_id' => $connection->id, 'external_id' => $operation->external_id],
        );
        $operation->order_id = $order->id;
        $result = ['order_id' => $order->id, 'reference' => $order->referenceCode(), 'status' => $order->status];
        $this->events->record($connection, 'order.accepted', ['external_id' => $operation->external_id, ...$result]);

        return $result;
    }

    private function resolveLines(int $client, array $lines): array
    {
        $resolved = $this->lineResolver->resolve($client, $lines, true, true, forOrder: true);
        if ($resolved['errors'] !== [] || $resolved['lines'] === []) {
            throw ValidationException::withMessages($resolved['errors'] ?: ['lines' => ['Se necesita una línea válida.']]);
        }

        return $resolved['lines'];
    }

    private function deliverEvent(IntegrationOperation $operation): array
    {
        $delivery = $this->simulator->deliverEvent($operation);

        return $delivery['http_status'] === 202 ? [$delivery, null] : [null, 'webhook_rejected'];
    }
}
