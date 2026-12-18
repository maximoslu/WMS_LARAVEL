<?php

namespace App\Services\Integrations;

use App\Models\DispatchManifestShipment;
use App\Models\GoodsDispatch;
use App\Models\IntegrationBuyerGrant;
use App\Models\IntegrationBuyerReturn;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class BuyerOperations
{
    private const REASONS = ['damaged', 'wrong_item', 'other'];

    public function summary(BuyerOperationContext $context): array
    {
        $order = MerchandiseRequest::query()->where('client_id', $context->clientId)->with('lines.item')->findOrFail($context->orderId);
        $dispatches = $context->dispatches()
            ->whereIn('status', [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED])
            ->addSelect(['delivered_at' => DispatchManifestShipment::query()->select('delivered_at')
                ->whereColumn('goods_dispatch_id', 'goods_dispatches.id')->whereNotNull('delivered_at')->latest('delivered_at')->limit(1)])
            ->withCasts(['delivered_at' => 'datetime'])->orderBy('id')->get();

        return [
            'reference' => $context->externalOrder,
            'status' => match ($order->status) {
                MerchandiseRequest::STATUS_CANCELLED => 'cancelled',
                MerchandiseRequest::STATUS_COMPLETED, MerchandiseRequest::STATUS_SENT => 'shipped',
                MerchandiseRequest::STATUS_PARTIALLY_FULFILLED => 'partially_shipped',
                default => 'processing',
            },
            'items' => $order->lines->map(fn (MerchandiseRequestLine $line): array => [
                'description' => $line->item?->description, 'units' => $line->requestedUnitsTotal(),
            ])->all(),
            'shipments' => $dispatches->map(fn (GoodsDispatch $dispatch): array => [
                'reference' => $dispatch->dispatchNumber(),
                'status' => $dispatch->delivered_at ? 'delivered' : 'shipped',
                'sent_at' => $dispatch->sent_at?->toISOString(),
                'delivered_at' => $dispatch->delivered_at?->toISOString(),
            ])->all(),
            'can_request_return' => $context->canRequestReturn && $dispatches->contains(fn (GoodsDispatch $dispatch): bool => $dispatch->stock_applied_at !== null),
        ];
    }

    /**
     * Call inside BuyerOperationAccess::withAuthorized using the returns.request ability.
     */
    public function requestReturn(BuyerOperationContext $context, string $key, array $input): array
    {
        abort_unless($context->canRequestReturn, 403);
        $data = Validator::make([...$input, 'key' => $key], [
            'key' => ['required', 'uuid'],
            'shipment_reference' => ['required', 'string', 'max:80'],
            'reason' => ['required', Rule::in(self::REASONS)],
            'comment' => ['nullable', 'string', 'max:1000'],
        ])->validate();
        $dispatch = $context->sentDispatch($data['shipment_reference']);
        $grant = IntegrationBuyerGrant::query()->findOrFail($context->buyerGrantId);
        $payload = ['dispatch_id' => $dispatch->id, 'reason' => $data['reason'], 'comment' => $data['comment'] ?? null];
        $fingerprint = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
        $request = $grant->returnRequests()->where('request_key', strtolower($key))->first();
        if ($request) {
            abort_unless(hash_equals($request->fingerprint, $fingerprint), 409);

            return $this->returnData($request);
        }

        $request = $grant->returnRequests()->create([
            ...$payload, 'fingerprint' => $fingerprint,
            'public_id' => (string) Str::uuid(), 'request_key' => strtolower($key),
        ]);

        return $this->returnData($request);
    }

    public function returnRequests(BuyerOperationContext $context): array
    {
        abort_unless($context->canRequestReturn, 403);

        return IntegrationBuyerReturn::query()
            ->where('grant_id', $context->buyerGrantId)->whereIn('dispatch_id', $context->dispatches()->select('id'))
            ->with(['dispatch', 'case'])->latest('id')->limit(50)->get()->map($this->returnData(...))->all();
    }

    private function returnData(IntegrationBuyerReturn $request): array
    {
        $case = $request->case;
        $matchesCase = $case && (int) $case->client_id === (int) $request->dispatch->client_id
            && (int) $case->goods_dispatch_id === (int) $request->dispatch_id;

        return [
            'reference' => $request->public_id, 'shipment_reference' => $request->dispatch->dispatchNumber(),
            'status' => $matchesCase ? $case->state : 'pending_review',
            'reason' => $request->reason, 'created_at' => $request->created_at->toISOString(),
        ];
    }
}
