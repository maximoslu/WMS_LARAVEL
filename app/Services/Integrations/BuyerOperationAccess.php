<?php

namespace App\Services\Integrations;

use App\Http\Middleware\IntegrationLabEnabled;
use App\Models\IntegrationBuyerGrant;
use App\Models\IntegrationConnection;
use App\Models\IntegrationOperation;
use App\Models\MerchandiseRequest;
use App\Services\Audit\AuditLogService;
use Closure;
use Illuminate\Support\Facades\DB;

final class BuyerOperationAccess
{
    public const READ = 'order.read';

    public const RETURNS = 'returns.request';

    public function __construct(private readonly AuditLogService $audit) {}

    public function issue(IntegrationConnection $connection, string $external, string $buyer, int $hours, bool $canReturn): array
    {
        abort_unless(IntegrationLabEnabled::enabled(), 404);

        return DB::transaction(function () use ($connection, $external, $buyer, $hours, $canReturn): array {
            $connection = $this->issuer($connection->id);
            $operation = $this->operation($connection, $external);
            $buyerHash = hash_hmac('sha256', $connection->id.'|'.$buyer, (string) config('app.key'));
            $grant = IntegrationBuyerGrant::query()->where('operation_id', $operation->id)->lockForUpdate()->first();
            abort_if($grant && ! hash_equals($grant->buyer_ref_hash, $buyerHash), 409, 'El pedido ya tiene otra identidad de comprador.');

            $token = 'wms_buyer_'.bin2hex(random_bytes(32));
            $grant ??= new IntegrationBuyerGrant(['operation_id' => $operation->id, 'buyer_ref_hash' => $buyerHash]);
            $grant->fill([
                'token_hash' => hash('sha256', $token),
                'can_request_return' => $canReturn,
                'expires_at' => now()->addHours(max(1, min(168, $hours))),
                'revoked_at' => null,
            ])->save();
            $this->record('integration_buyer_access_issued', 'Acceso limitado a un pedido emitido.', $connection, $grant);

            return ['grant_id' => $grant->id, 'token' => $token, 'expires_at' => $grant->expires_at->toISOString(),
                'abilities' => $canReturn ? [self::READ, self::RETURNS] : [self::READ]];
        }, 3);
    }

    public function revoke(IntegrationConnection $connection, string $external): void
    {
        abort_unless(IntegrationLabEnabled::enabled(), 404);

        DB::transaction(function () use ($connection, $external): void {
            $connection = $this->issuer($connection->id);
            $operation = $this->operation($connection, $external);
            $grant = IntegrationBuyerGrant::query()->where('operation_id', $operation->id)->lockForUpdate()->firstOrFail();
            if ($grant->revoked_at === null) {
                $grant->update(['revoked_at' => now()]);
                $this->record('integration_buyer_access_revoked', 'Acceso del comprador revocado.', $connection, $grant);
            }
        }, 3);
    }

    public function withAuthorized(string $token, string $ability, Closure $use): mixed
    {
        abort_unless(IntegrationLabEnabled::enabled(), 404);
        abort_unless(preg_match('/\Awms_buyer_[a-f0-9]{64}\z/', $token), 401);
        $hash = hash('sha256', $token);
        $identity = IntegrationBuyerGrant::query()->where('token_hash', $hash)->first();
        abort_unless($identity, 401);
        $operation = IntegrationOperation::query()->findOrFail($identity->operation_id);

        return DB::transaction(function () use ($identity, $operation, $hash, $ability, $use): mixed {
            $connection = IntegrationConnection::query()->lockForUpdate()->findOrFail($operation->connection_id);
            $grant = IntegrationBuyerGrant::query()->lockForUpdate()->findOrFail($identity->id);
            abort_unless(hash_equals($grant->token_hash, $hash) && $grant->revoked_at === null
                && $grant->expires_at->isFuture() && $connection->isUsable() && $connection->permits('buyer.grants'), 401);
            abort_unless($ability === self::READ || ($ability === self::RETURNS && $grant->can_request_return), 403);
            $order = MerchandiseRequest::query()->where('client_id', $connection->client_id)->findOrFail($operation->order_id);

            return $use(new BuyerOperationContext($connection->client_id, $order->id, $grant->id, $operation->external_id, $grant->can_request_return));
        }, 3);
    }

    private function issuer(int $id): IntegrationConnection
    {
        $connection = IntegrationConnection::query()->lockForUpdate()->findOrFail($id);
        abort_unless($connection->isUsable(), 401);
        abort_unless($connection->permits('buyer.grants'), 403);

        return $connection;
    }

    private function operation(IntegrationConnection $connection, string $external): IntegrationOperation
    {
        return $connection->operations()->where('kind', IntegrationOperation::ORDER)
            ->where('external_id', strtolower($external))->where('status', IntegrationOperation::SUCCEEDED)
            ->whereNotNull('order_id')->firstOrFail();
    }

    private function record(string $event, string $description, IntegrationConnection $connection, IntegrationBuyerGrant $grant): void
    {
        $this->audit->record(
            event: $event, module: 'integrations', description: $description,
            auditable: $grant, user: $connection->actor, clientId: $connection->client_id,
            newValues: ['operation_id' => $grant->operation_id, 'can_request_return' => $grant->can_request_return],
            source: 'integration',
        );
    }
}
