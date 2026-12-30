<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Requests\StoreMobilePortalDraftRequest;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\User;
use App\Services\MerchandiseRequests\MerchandiseRequestCreationService;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileApiResponse;
use App\Support\Mobile\MobileProblem;
use App\Support\Stock\StockVariantCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\DB;
use JsonException;
use stdClass;

final class PortalDraftController
{
    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $access,
        private readonly MerchandiseRequestCreationService $creation,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $key = $request->header('Idempotency-Key');
        abort_unless(is_string($key) && preg_match(self::UUID, $key) === 1, 422);
        abort_if(strlen($request->getContent()) > 32768, 422);
        try {
            $body = json_decode($request->getContent(), false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new MobileProblem(422, 'validation_failed');
        }
        abort_unless($body instanceof stdClass, 422);
        $fingerprint = hash('sha256', json_encode($this->canonical($request->json()->all()), JSON_THROW_ON_ERROR));
        $correlation = MobileApiResponse::correlation($request);

        $result = $this->sessions->withLockedActor($request, function (User $actor) use ($request, $key, $fingerprint, $correlation): array {
            $clientId = $this->clientId($actor);
            try {
                DB::table('mobile_portal_draft_receipts')->insert([
                    'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $clientId,
                    'fingerprint' => $fingerprint, 'correlation_id' => $correlation,
                ]);
            } catch (UniqueConstraintViolationException) {
                $saved = $this->visibleReceipt($actor, $clientId, $key, lock: true);
                if (! hash_equals($saved->fingerprint, $fingerprint)) {
                    throw new MobileProblem(409, 'idempotency_conflict');
                }

                return $this->encode($saved);
            }

            $input = StoreMobilePortalDraftRequest::createFrom($request, new StoreMobilePortalDraftRequest);
            $input->setUserResolver(static fn () => $actor);
            $input->setContainer(app())->setRedirector(app(Redirector::class));
            $input->validateResolved();
            $draft = $this->creation->create(
                $clientId, $actor, [
                    'service_level' => $input->input('service_level'),
                    'camion_propio' => $input->boolean('camion_propio'),
                    'delivery_address_override' => $input->boolean('delivery_address_override'),
                    'delivery_address_text' => $input->input('delivery_address_text'),
                    'notes' => $input->input('notes'),
                ], $input->validatedLines(), draft: true, auditSource: 'mobile_lab',
                auditCorrelationId: $correlation,
            );
            DB::table('mobile_portal_draft_receipts')->where('operation_key', $key)->update([
                'merchandise_request_id' => $draft->id, 'completed_at' => now(),
            ]);

            return $this->encode($this->visibleReceipt($actor, $clientId, $key, lock: true));
        });

        return response()->json($result, 201);
    }

    public function operation(Request $request, string $key): JsonResponse
    {
        abort_unless(preg_match(self::UUID, $key) === 1, 404);
        $actor = $this->sessions->user($request);

        return response()->json($this->encode($this->visibleReceipt($actor, $this->clientId($actor), $key)));
    }

    public function index(Request $request): JsonResponse
    {
        $drafts = $this->visibleDrafts($request->user());
        $page = $this->pageNumber($request);
        $results = $drafts->withCount('lines')->orderByDesc('created_at')->orderByDesc('id')->simplePaginate(25, page: $page);

        return response()->json([
            'items' => $results->getCollection()->map($this->draftSummary(...))->values(),
            'page' => $page,
            'nextPage' => $results->hasMorePages() && $page < 1000 ? $page + 1 : null,
        ]);
    }

    public function show(Request $request, string $draftId): JsonResponse
    {
        $drafts = $this->visibleDrafts($request->user());
        $id = filter_var($draftId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);
        $page = $this->pageNumber($request);
        $draft = $drafts->withCount('lines')->findOrFail($id);
        $lines = $draft->lines()->with(['item' => fn ($query) => $query->where('client_id', $draft->client_id)])
            ->orderBy('id')->simplePaginate(25, page: $page);

        return response()->json($this->draftSummary($draft) + [
            'notes' => $draft->notes,
            'serviceLevelLabel' => $draft->serviceLevelLabel(),
            'lines' => $lines->getCollection()->map(static fn (MerchandiseRequestLine $line): array => [
                'id' => (string) $line->id,
                'sku' => $line->item?->sku,
                'lot' => $line->lot,
                'quantityLabel' => $line->requestedQuantityLabel(),
            ])->values(),
            'page' => $page,
            'nextPage' => $lines->hasMorePages() && $page < 1000 ? $page + 1 : null,
        ]);
    }

    public function options(Request $request, StockVariantCatalog $catalog): JsonResponse
    {
        $clientId = $this->clientId($this->sessions->user($request));
        $input = $request->validate(['query' => ['required', 'string', 'min:2', 'max:120']]);
        $variants = $catalog->search($input['query'], $clientId, 15, true, true, forOrder: true, includeBoxes: true);

        return response()->json(['items' => array_map(static fn (array $variant): array => [
            'id' => $variant['variant_key'],
            'sku' => $variant['sku'],
            'description' => $variant['description'],
            'lot' => $variant['lot'],
            'quantityMin' => $variant['quantity_min'],
            'quantityMax' => $variant['quantity_max'],
            'selection' => [
                'item_id' => $variant['item_id'],
                'line_type' => $variant['line_type'],
                'stock_pallet_id' => $variant['stock_pallet_id'],
                'stock_peak_index' => $variant['stock_peak_index'],
                'box_name' => $variant['box_name'] ?? null,
                'box_factor' => $variant['box_factor'] ?? null,
            ],
        ], $variants)]);
    }

    private function clientId(User $actor): int
    {
        abort_unless(config('mobile.portal_drafts') === true, 404);
        abort_unless($this->access->portalOwner($actor), 403);

        return (int) $actor->client_id;
    }

    private function visibleDrafts(User $actor): Builder
    {
        return MerchandiseRequest::query()->where('client_id', $this->clientId($actor))
            ->where('requested_by', $actor->id)->where('status', MerchandiseRequest::STATUS_DRAFT);
    }

    private function pageNumber(Request $request): int
    {
        return (int) ($request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:1000']])['page'] ?? 1);
    }

    private function draftSummary(MerchandiseRequest $draft): array
    {
        return [
            'id' => (string) $draft->id,
            'reference' => $draft->referenceCode(),
            'createdAt' => $draft->created_at?->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
            'lineCount' => (int) $draft->lines_count,
        ];
    }

    private function visibleReceipt(User $actor, int $clientId, string $key, bool $lock = false): object
    {
        $saved = DB::table('mobile_portal_draft_receipts')->where('operation_key', $key)
            ->where('actor_id', $actor->id)->where('client_id', $clientId)->whereNotNull('completed_at')
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_unless($saved && MerchandiseRequest::query()->whereKey($saved->merchandise_request_id)
            ->where('client_id', $clientId)->where('requested_by', $actor->id)->exists(), 404);

        return $saved;
    }

    private function encode(object $saved): array
    {
        return [
            'key' => $saved->operation_key,
            'operation' => 'portal.order-draft.create',
            'state' => 'completed',
            'subjectId' => (string) $saved->merchandise_request_id,
            'correlationId' => $saved->correlation_id,
            'recordedAt' => CarbonImmutable::parse($saved->completed_at)->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }

    private function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map($this->canonical(...), $value);
    }
}
