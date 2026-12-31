<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileSessionService;
use App\Services\Returns\ClientReturns;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use JsonException;
use stdClass;

final class PortalReturnRequestController
{
    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $access,
        private readonly ClientReturns $returns,
    ) {}

    public function options(Request $request, string $shipmentId): JsonResponse
    {
        return $this->sessions->withLockedActor($request, function (User $actor) use ($request, $shipmentId): JsonResponse {
            $this->authorize($actor);
            $input = $request->validate([
                'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
                'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            ]);
            $options = $this->returns->requestOptions(
                $actor, $this->numericId($shipmentId, 'expedicion-', 404), (int) ($input['page'] ?? 1), (int) ($input['limit'] ?? 25),
            );

            return response()->json([
                'shipmentId' => $shipmentId, 'expeditionReference' => $options['expedition'], 'orderReference' => $options['order'],
                'items' => array_map(static fn (array $line): array => [
                    'id' => 'partida-'.$line['movement_id'], 'warehouseId' => (string) $line['warehouse_id'],
                    'warehouseName' => $line['warehouse'], 'article' => $line['sku'], 'lot' => $line['lot'],
                    'shippedUnits' => $line['shipped_units'], 'requestableUnits' => $line['requestable_units'],
                ], $options['lines']),
                'page' => $options['page'], 'nextPage' => $options['next_page'],
            ]);
        });
    }

    public function store(Request $request, string $shipmentId): JsonResponse
    {
        return $this->sessions->withLockedActor($request, function (User $actor) use ($request, $shipmentId): JsonResponse {
            $this->authorize($actor);
            $key = $request->header('Idempotency-Key');
            abort_unless(is_string($key) && preg_match(self::UUID, $key) === 1 && $request->query() === [], 422);
            abort_unless($request->isJson(), 415);
            abort_if(strlen($request->getContent()) > 32768, 413);
            try {
                $body = json_decode($request->getContent(), false, 8, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new MobileProblem(422, 'validation_failed');
            }
            abort_unless($body instanceof stdClass && is_array($body->lines ?? null)
                && array_diff(array_keys((array) $body), ['lines', 'reason', 'externalReference']) === [], 422);
            $input = $request->validate([
                'lines' => ['required', 'array', 'list', 'min:1', 'max:100'],
                'lines.*' => ['required', 'array:id,quantity'],
                'lines.*.id' => ['required', 'string', 'regex:/\Apartida-[1-9][0-9]{0,18}\z/', 'distinct:strict'],
                'lines.*.quantity' => ['required', 'integer:strict', 'min:1', 'max:2147483647'],
                'reason' => ['required', 'string', 'max:1000'],
                'externalReference' => ['nullable', 'string', 'max:120'],
            ]);
            $lines = array_map(fn (array $line): array => [
                'movement_id' => $this->numericId($line['id'], 'partida-', 422), 'quantity' => $line['quantity'],
            ], $input['lines']);
            $receipt = $this->returns->requestWithReceipt(
                $actor, $this->numericId($shipmentId, 'expedicion-', 404), $lines, $input['reason'], $key, $input['externalReference'] ?? null,
            );

            return response()->json($this->encode($receipt), 201);
        });
    }

    public function operation(Request $request, string $key): JsonResponse
    {
        abort_unless(preg_match(self::UUID, $key) === 1, 404);

        return $this->sessions->withLockedActor($request, function (User $actor) use ($key): JsonResponse {
            $this->authorize($actor);

            return response()->json($this->encode($this->returns->requestReceipt($actor, $key)));
        });
    }

    private function authorize(User $actor): void
    {
        abort_unless($this->access->portalOwner($actor), 403);
        abort_unless($this->access->portalReturnRequestsEnabled($actor), 404);
    }

    private function numericId(string $value, string $prefix, int $status): int
    {
        $raw = substr($value, strlen($prefix));
        $id = (int) $raw;
        abort_unless($id > 0 && (string) $id === $raw, $status);

        return $id;
    }

    private function encode(array $receipt): array
    {
        return [
            'key' => $receipt['key'], 'shipmentId' => 'expedicion-'.$receipt['dispatch_id'],
            'returnId' => $receipt['public_id'], 'reference' => $receipt['reference'],
            'state' => 'requested', 'requestedAt' => $receipt['requested_at'],
        ];
    }
}
