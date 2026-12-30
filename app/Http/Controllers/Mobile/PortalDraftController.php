<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Requests\StoreMerchandiseRequestRequest;
use App\Http\Requests\StoreMobilePortalDraftRequest;
use App\Models\AuditLog;
use App\Models\MerchandiseRequest;
use App\Models\MerchandiseRequestLine;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\MerchandiseRequests\MerchandiseRequestCreationService;
use App\Services\MerchandiseRequests\MerchandiseRequestScheduleService;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileApiResponse;
use App\Support\Mobile\MobileProblem;
use App\Support\Stock\StockVariantCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\DB;
use JsonException;
use stdClass;
use Symfony\Component\HttpFoundation\InputBag;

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

    public function editState(Request $request, string $draftId): JsonResponse
    {
        $state = $this->sessions->withLockedActor($request, function (User $actor) use ($draftId): array {
            $this->editClientId($actor);
            $draft = $this->visibleDrafts($actor)->sharedLock()->findOrFail($this->parseDraftId($draftId));
            $lines = $this->versionedLines($draft);
            $state = [
                'subjectId' => (string) $draft->id,
                'version' => $this->draftVersion($draft, $lines),
                'draft' => $this->draftPayload($draft, $lines),
            ];
            if (strlen(json_encode(['version' => $state['version'], 'draft' => $state['draft']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)) > 8192) {
                throw new MobileProblem(422, 'draft_too_large');
            }

            return $state;
        });

        return response()->json($state);
    }

    public function edit(Request $request, string $draftId): JsonResponse
    {
        $key = $request->header('Idempotency-Key');
        abort_unless(is_string($key) && preg_match(self::UUID, $key) === 1 && $request->query() === [], 422);
        abort_unless($request->isJson(), 415);
        abort_if(strlen($request->getContent()) > 8192, 413);
        try {
            $body = json_decode($request->getContent(), false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new MobileProblem(422, 'validation_failed');
        }
        abort_unless($body instanceof stdClass && count((array) $body) === 2
            && is_string($body->version ?? null) && preg_match('/\A[0-9a-f]{64}\z/', $body->version) === 1
            && ($body->draft ?? null) instanceof stdClass && is_array($body->draft->lines ?? null), 422);
        $payload = $request->json('draft');
        $fields = ['lines', 'notes', 'service_level', 'camion_propio', 'delivery_address_override', 'delivery_address_text'];
        abort_unless(is_array($payload) && count($payload) === count($fields) && array_diff($fields, array_keys($payload)) === [], 422);
        $id = $this->parseDraftId($draftId);
        $version = $body->version;
        $fingerprint = hash('sha256', json_encode($this->canonical([$id, $version, $payload]), JSON_THROW_ON_ERROR));
        $correlation = MobileApiResponse::correlation($request);

        $result = $this->sessions->withLockedActor($request, function (User $actor) use ($request, $key, $id, $version, $payload, $fingerprint, $correlation): array {
            $clientId = $this->editClientId($actor);
            $draft = $this->visibleDrafts($actor)->lockForUpdate()->findOrFail($id);
            try {
                DB::table('mobile_portal_draft_edit_receipts')->insert([
                    'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $clientId,
                    'merchandise_request_id' => $id, 'fingerprint' => $fingerprint, 'correlation_id' => $correlation,
                ]);
            } catch (UniqueConstraintViolationException) {
                $saved = $this->visibleEditReceipt($actor, $clientId, $key, lock: true);
                if (! hash_equals($saved->fingerprint, $fingerprint)) {
                    throw new MobileProblem(409, 'idempotency_conflict');
                }

                return $this->encodeEdit($saved);
            }

            $lines = $this->versionedLines($draft);
            if (! hash_equals($this->draftVersion($draft, $lines), $version)) {
                throw new MobileProblem(409, 'draft_version_conflict');
            }
            $input = StoreMobilePortalDraftRequest::createFrom($request, new StoreMobilePortalDraftRequest);
            $input->setJson(new InputBag($payload));
            $input->setUserResolver(static fn () => $actor);
            $input->setContainer(app())->setRedirector(app(Redirector::class));
            $input->validateResolved();
            $this->creation->replaceDraft($draft, $actor, $input->draftAttributes(), $input->validatedLines(),
                submit: false, auditSource: 'mobile_lab', auditCorrelationId: $correlation);
            $draft->refresh();
            DB::table('mobile_portal_draft_edit_receipts')->where('operation_key', $key)->update([
                'version' => $this->draftVersion($draft, $this->versionedLines($draft)),
                'completed_at' => now(),
            ]);

            return $this->encodeEdit($this->visibleEditReceipt($actor, $clientId, $key, lock: true));
        });

        return response()->json($result);
    }

    public function editOperation(Request $request, string $key): JsonResponse
    {
        abort_unless(preg_match(self::UUID, $key) === 1, 404);
        $actor = $this->sessions->user($request);
        $saved = $this->visibleEditReceipt($actor, $this->editClientId($actor), $key);
        $this->visibleDrafts($actor)->findOrFail($saved->merchandise_request_id);

        return response()->json($this->encodeEdit($saved));
    }

    public function operation(Request $request, string $key): JsonResponse
    {
        abort_unless(preg_match(self::UUID, $key) === 1, 404);
        $actor = $this->sessions->user($request);

        return response()->json($this->encode($this->visibleReceipt($actor, $this->clientId($actor), $key)));
    }

    public function submitState(Request $request, string $draftId, MerchandiseRequestScheduleService $schedule): JsonResponse
    {
        $state = $this->sessions->withLockedActor($request, function (User $actor) use ($draftId, $schedule): array {
            $this->requireSubmitCapability($actor);
            $draft = $this->visibleDrafts($actor)->sharedLock()->findOrFail($this->parseDraftId($draftId));

            return [
                'subjectId' => (string) $draft->id,
                'version' => $this->draftVersion($draft, $this->versionedLines($draft)),
                'scheduleWarning' => $schedule->preSubmissionWarning(),
            ];
        });

        return response()->json($state);
    }

    public function submit(Request $request, string $draftId, MerchandiseRequestScheduleService $schedule): JsonResponse
    {
        $key = $request->header('Idempotency-Key');
        abort_unless(is_string($key) && preg_match(self::UUID, $key) === 1 && $request->query() === [], 422);
        abort_unless($request->isJson(), 415);
        abort_if(strlen($request->getContent()) > 1024, 413);
        try {
            $body = json_decode($request->getContent(), false, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new MobileProblem(422, 'validation_failed');
        }
        abort_unless($body instanceof stdClass && count((array) $body) === 1
            && is_string($body->version ?? null) && preg_match('/\A[0-9a-f]{64}\z/', $body->version) === 1, 422);
        $id = $this->parseDraftId($draftId);
        $version = $body->version;
        $correlation = MobileApiResponse::correlation($request);

        $receipt = $this->sessions->withLockedActor($request, function (User $actor) use ($request, $schedule, $id, $key, $version, $correlation): array {
            $this->requireSubmitCapability($actor);
            $draft = $this->ownedOrders($actor)->lockForUpdate()->findOrFail($id);
            try {
                DB::table('mobile_portal_draft_submit_receipts')->insert([
                    'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $draft->client_id,
                    'merchandise_request_id' => $id, 'version' => $version, 'correlation_id' => $correlation,
                ]);
            } catch (UniqueConstraintViolationException) {
                $saved = $this->visibleSubmitReceipt($actor, $key, lock: true);
                if ((int) $saved->merchandise_request_id !== $id || ! hash_equals($saved->version, $version)) {
                    throw new MobileProblem(409, 'idempotency_conflict');
                }

                return $this->encodeSubmit($saved);
            }

            if (! $draft->isDraft()) {
                throw new MobileProblem(409, 'draft_already_submitted');
            }
            $lines = $this->versionedLines($draft);
            if (! hash_equals($this->draftVersion($draft, $lines), $version)) {
                throw new MobileProblem(409, 'draft_version_conflict');
            }

            $input = StoreMerchandiseRequestRequest::createFrom($request, new StoreMerchandiseRequestRequest);
            $input->setJson(new InputBag($this->draftPayload($draft, $lines) + ['submit_action' => 'submit']));
            $input->setUserResolver(static fn () => $actor);
            $input->setContainer(app())->setRedirector(app(Redirector::class));
            $input->validateResolved();
            $validated = $input->validatedLines();
            $this->requireSameSubmissionLines($lines, $validated);
            $audit = $this->creation->replaceDraft($draft, $actor, $input->draftAttributes(), $validated,
                submit: true, auditSource: 'mobile_lab', auditCorrelationId: $correlation);

            DB::table('mobile_portal_draft_submit_receipts')->where('operation_key', $key)->update([
                'order_reference' => $draft->referenceCode(),
                'schedule_warning' => $schedule->postSubmissionWarning($audit->occurred_at),
                'completed_at' => $audit->occurred_at,
            ]);

            return $this->encodeSubmit($this->visibleSubmitReceipt($actor, $key, lock: true));
        });

        return response()->json($receipt);
    }

    public function submitOperation(Request $request, string $key): JsonResponse
    {
        abort_unless(preg_match(self::UUID, $key) === 1, 404);
        $actor = $this->sessions->user($request);
        $this->requireSubmitCapability($actor);

        return response()->json($this->encodeSubmit($this->visibleSubmitReceipt($actor, $key)));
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
        return $this->ownedOrders($actor)->where('status', MerchandiseRequest::STATUS_DRAFT);
    }

    private function ownedOrders(User $actor): Builder
    {
        return MerchandiseRequest::query()->where('client_id', $this->clientId($actor))
            ->where('requested_by', $actor->id);
    }

    private function requireSubmitCapability(User $actor): void
    {
        abort_unless(config('mobile.portal_draft_submit') === true, 404);
        $this->clientId($actor);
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

    private function editClientId(User $actor): int
    {
        abort_unless(config('mobile.portal_draft_edit') === true, 404);

        return $this->clientId($actor);
    }

    private function parseDraftId(string $draftId): int
    {
        $id = filter_var($draftId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        return $id;
    }

    /** @return Collection<int, MerchandiseRequestLine> */
    private function versionedLines(MerchandiseRequest $draft): Collection
    {
        if ($draft->goodsDispatches()->exists() || StockReservation::query()->where('merchandise_request_id', $draft->id)->exists()) {
            throw new MobileProblem(409, 'draft_not_editable');
        }
        $lines = $draft->lines()->with(['item:id,client_id', 'stockPallet:id,client_id'])->orderBy('id')->limit(51)->get();
        if ($lines->count() > 50) {
            throw new MobileProblem(422, 'draft_too_large');
        }
        if ($lines->contains(fn (MerchandiseRequestLine $line): bool => $line->item?->client_id !== $draft->client_id
            || ($line->stock_pallet_id !== null && $line->stockPallet?->client_id !== $draft->client_id)
            || ($line->box_package !== null && (int) ($line->box_package['units_per_box'] ?? 0) < 1))) {
            throw new MobileProblem(409, 'draft_not_editable');
        }

        return $lines;
    }

    private function draftVersion(MerchandiseRequest $draft, Collection $lines): string
    {
        // The last audit identity changes even for two canonical saves within the same second.
        $lastSave = AuditLog::query()->where('auditable_type', $draft->getMorphClass())->where('auditable_id', $draft->id)
            ->where('event', 'merchandise_request_draft_saved')->max('id');
        $snapshot = $this->canonical([$draft->getAttributes(), $lines->map->getAttributes()->all(), $lastSave]);

        return hash_hmac('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    private function visibleEditReceipt(User $actor, int $clientId, string $key, bool $lock = false): object
    {
        $saved = DB::table('mobile_portal_draft_edit_receipts')->where('operation_key', $key)
            ->where('actor_id', $actor->id)->where('client_id', $clientId)->whereNotNull('completed_at')
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_unless($saved, 404);

        return $saved;
    }

    private function encodeEdit(object $saved): array
    {
        return [
            'key' => $saved->operation_key,
            'operation' => 'portal.order-draft.edit',
            'state' => 'completed',
            'subjectId' => (string) $saved->merchandise_request_id,
            'correlationId' => $saved->correlation_id,
            'recordedAt' => CarbonImmutable::parse($saved->completed_at)->utc()->format('Y-m-d\TH:i:s\Z'),
            'version' => $saved->version,
        ];
    }

    /** @param Collection<int, MerchandiseRequestLine> $lines */
    private function draftPayload(MerchandiseRequest $draft, Collection $lines): array
    {
        return [
            'notes' => $draft->notes,
            'service_level' => $draft->service_level?->value,
            'camion_propio' => (bool) $draft->camion_propio,
            'delivery_address_override' => (bool) $draft->delivery_address_override,
            'delivery_address_text' => $draft->delivery_address_text,
            'lines' => $lines->map(fn (MerchandiseRequestLine $line): array => $line->draftSelection())->all(),
        ];
    }

    /** @param Collection<int, MerchandiseRequestLine> $lines */
    private function requireSameSubmissionLines(Collection $lines, array $validated): void
    {
        if ($lines->count() !== count($validated)) {
            throw new MobileProblem(409, 'draft_contents_changed');
        }

        foreach ($lines as $index => $line) {
            $resolved = new MerchandiseRequestLine($validated[$index]);
            if ($resolved->draftSelection() !== $line->draftSelection() || $resolved->lot !== $line->lot
                || $resolved->requestedUnitsTotal() !== $line->requestedUnitsTotal()) {
                throw new MobileProblem(409, 'draft_contents_changed');
            }
        }
    }

    private function visibleSubmitReceipt(User $actor, string $key, bool $lock = false): object
    {
        $saved = DB::table('mobile_portal_draft_submit_receipts')->where('operation_key', $key)
            ->where('actor_id', $actor->id)->where('client_id', $actor->client_id)->whereNotNull('completed_at')
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_unless($saved && $this->ownedOrders($actor)->whereKey($saved->merchandise_request_id)->exists(), 404);

        return $saved;
    }

    private function encodeSubmit(object $saved): array
    {
        return [
            'key' => $saved->operation_key,
            'operation' => 'portal.order-draft.submit',
            'state' => 'completed',
            'subjectId' => (string) $saved->merchandise_request_id,
            'correlationId' => $saved->correlation_id,
            'recordedAt' => CarbonImmutable::parse($saved->completed_at, config('app.timezone'))->utc()->format('Y-m-d\TH:i:s\Z'),
            'orderId' => 'pedido-'.$saved->merchandise_request_id,
            'reference' => $saved->order_reference,
            'scheduleWarning' => $saved->schedule_warning,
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
