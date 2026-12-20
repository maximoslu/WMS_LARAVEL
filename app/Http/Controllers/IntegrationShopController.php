<?php

namespace App\Http\Controllers;

use App\Enums\MerchandiseRequestServiceLevel;
use App\Models\IntegrationConnection;
use App\Models\IntegrationOperation;
use App\Models\IntegrationShopVariant;
use App\Models\Item;
use App\Services\Integrations\IntegrationQueue;
use App\Support\WmsLineType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class IntegrationShopController extends Controller
{
    private const IDENTIFIER = 'regex:/\A[A-Za-z0-9._-]{1,100}\z/';

    public function variants(Request $request): JsonResponse
    {
        $filter = $request->validate(['after_id' => ['sometimes', 'integer', 'min:0']]);
        $connection = $this->shop($request);
        $rows = $connection->variants()->where('id', '>', $filter['after_id'] ?? 0)->with('item')
            ->orderBy('id')->limit(51)->get();
        $page = $rows->take(50);

        return response()->json(['data' => $page->map($this->variantData(...))->values(),
            'next_after_id' => $rows->count() > 50 ? $page->last()->id : null]);
    }

    public function map(Request $request, string $sku): JsonResponse
    {
        $data = $request->validate([
            'item_id' => ['required', 'integer', 'min:1'],
            'line_type' => ['required', Rule::in([WmsLineType::UNIT, WmsLineType::PALLET])],
            'simulated_available' => ['sometimes', 'integer', 'min:0', 'max:4294967295'],
        ]);
        $connection = $this->shop($request);
        $variant = DB::transaction(function () use ($connection, $sku, $data): IntegrationShopVariant {
            $connection = IntegrationConnection::query()->lockForUpdate()->findOrFail($connection->id);
            abort_unless($connection->isUsable() && $connection->permits('shop.manage'), 403);
            $item = Item::query()->where('client_id', $connection->client_id)->findOrFail($data['item_id']);
            $variant = $connection->variants()->firstOrNew(['external_sku' => strtolower($sku)]);
            abort_if($variant->exists && ((int) $variant->item_id !== $item->id || $variant->line_type !== $data['line_type']),
                409, 'El identificador de variante ya está vinculado a otro artículo o modalidad.');
            $variant->fill($data)->save();

            return $variant->setRelation('item', $item);
        }, 3);

        return response()->json($this->variantData($variant));
    }

    public function order(Request $request, IntegrationQueue $queue): JsonResponse
    {
        $data = $request->validate(['external_id' => ['required', 'string', self::IDENTIFIER], ...$this->orderRules()]);
        $connection = $this->orderShop($request);

        return $this->enqueue($request, $queue, $connection, IntegrationOperation::ORDER, strtolower($data['external_id']),
            $this->resolveOrder($connection, $data));
    }

    public function change(Request $request, string $external, IntegrationQueue $queue): JsonResponse
    {
        $data = $request->validate(['revision' => ['required', 'integer', 'min:1', 'max:2147483647'], ...$this->orderRules()]);
        $connection = $this->orderShop($request);
        $external = strtolower($external);

        return $this->enqueue($request, $queue, $connection, IntegrationOperation::SHOP_CHANGE, hash('sha256', $external.':'.$data['revision']),
            ['order' => $external, 'revision' => (int) $data['revision'], ...$this->resolveOrder($connection, $data)]);
    }

    public function cancel(Request $request, string $external, IntegrationQueue $queue): JsonResponse
    {
        $connection = $this->orderShop($request);
        $external = strtolower($external);

        return $this->enqueue($request, $queue, $connection, IntegrationOperation::SHOP_CANCEL, $external, ['order' => $external]);
    }

    private function orderRules(): array
    {
        return [
            'service_level' => ['required', Rule::enum(MerchandiseRequestServiceLevel::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'lines.*' => ['required', 'array:sku,quantity'],
            'lines.*.sku' => ['required', 'string', self::IDENTIFIER],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
        ];
    }

    private function resolveOrder(IntegrationConnection $connection, array $data): array
    {
        $skus = array_map(fn (array $line) => strtolower($line['sku']), $data['lines']);
        $variants = $connection->variants()->whereIn('external_sku', $skus)->get()->keyBy('external_sku');
        abort_unless($variants->count() === count(array_unique($skus)), 422, 'Alguna variante no está vinculada en esta tienda.');

        return [
            'channel' => 'shop_lab', 'service_level' => $data['service_level'], 'notes' => $data['notes'] ?? null,
            'lines' => array_map(function (array $line) use ($variants): array {
                $variant = $variants->get(strtolower($line['sku']));

                return ['item_id' => $variant->item_id, 'line_type' => $variant->line_type, 'quantity' => (int) $line['quantity']];
            }, $data['lines']),
        ];
    }

    private function shop(Request $request): IntegrationConnection
    {
        $connection = $request->attributes->get(IntegrationConnection::class);
        abort_unless($connection->provider === 'shop_lab' && $connection->store_code !== null, 404);
        abort_unless($connection->permits('shop.manage'), 403);

        return $connection;
    }

    private function orderShop(Request $request): IntegrationConnection
    {
        $connection = $this->shop($request);
        abort_unless($connection->permits('orders.write'), 403);

        return $connection;
    }

    private function enqueue(Request $request, IntegrationQueue $queue, IntegrationConnection $connection, string $kind, string $external, array $data): JsonResponse
    {
        $key = Validator::make(['idempotency_key' => $request->header('Idempotency-Key')], [
            'idempotency_key' => ['required', 'string', self::IDENTIFIER],
        ])->validate()['idempotency_key'];
        $op = $queue->enqueue($connection, $kind, strtolower($key), $external, $data);

        return response()->json(['id' => $op->id, 'status' => $op->status], $op->status === IntegrationOperation::PENDING ? 202 : 200,
            ['Location' => url('/api/v1/operations/'.$op->id), 'Cache-Control' => 'no-store']);
    }

    private function variantData(IntegrationShopVariant $variant): array
    {
        return [
            'id' => $variant->id, 'sku' => $variant->external_sku, 'item_id' => $variant->item_id,
            'description' => $variant->item?->description, 'line_type' => $variant->line_type,
            'available_units' => $variant->simulated_available, 'reconciled_at' => $variant->reconciled_at?->toISOString(),
        ];
    }
}
