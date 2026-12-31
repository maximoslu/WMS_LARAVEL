<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Middleware\EnsureClientPortalAccess;
use App\Http\Middleware\EnsureClientPortalSelfService;
use App\Models\PortalCase;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\ClientPortal\PortalCaseOpening;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileApiResponse;
use App\Support\Mobile\MobileProblem;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use JsonException;
use stdClass;

final class PortalIncidentCaseController
{
    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    private const RECEIPTS = 'mobile_portal_incident_case_receipts';

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $access,
        private readonly PortalCaseOpening $opening,
        private readonly AuditLogService $audit,
    ) {}

    public function store(Request $request): JsonResponse
    {
        abort_unless(config('mobile.portal_incident_cases') === true, 404);
        $key = $request->header('Idempotency-Key');
        abort_unless(is_string($key) && preg_match(self::UUID, $key) === 1 && $request->query() === [], 422);
        abort_unless($request->isJson(), 415);
        try {
            $body = json_decode($request->getContent(), false, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new MobileProblem(422, 'validation_failed');
        }
        abort_unless($body instanceof stdClass && count((array) $body) === 2
            && property_exists($body, 'subject') && property_exists($body, 'body'), 422);
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:'.PortalCase::SUBJECT_LIMIT],
            'body' => ['required', 'string', 'max:'.PortalCase::MESSAGE_LIMIT],
        ]);
        $fingerprint = hash('sha256', json_encode([$data['subject'], $data['body']], JSON_THROW_ON_ERROR));
        $correlation = MobileApiResponse::correlation($request);

        $receipt = $this->sessions->withLockedActor($request, function (User $actor) use ($data, $key, $fingerprint, $correlation): array {
            $this->authorizeCase($actor);
            try {
                DB::table(self::RECEIPTS)->insert([
                    'operation_key' => $key, 'actor_id' => $actor->id, 'client_id' => $actor->client_id,
                    'fingerprint' => $fingerprint, 'correlation_id' => $correlation,
                ]);
            } catch (UniqueConstraintViolationException) {
                $saved = $this->visibleReceipt($actor, $key, lock: true);
                if (! hash_equals($saved->fingerprint, $fingerprint)) {
                    throw new MobileProblem(409, 'idempotency_conflict');
                }

                return $this->encode($saved);
            }

            $case = $this->opening->open($actor, $data['subject'], PortalCase::CATEGORY_INCIDENT, $data['body']);
            $entry = $this->audit->record(
                'mobile_portal_incident_case_created', 'portal_cases', 'Caso de incidencia abierto desde el laboratorio móvil.',
                auditable: $case, user: $actor, clientId: $actor->client_id, correlationId: $correlation, source: 'mobile_lab',
            );
            DB::table(self::RECEIPTS)->where('operation_key', $key)->update([
                'case_public_id' => $case->public_id, 'completed_at' => $entry->occurred_at,
            ]);

            return $this->encode($this->visibleReceipt($actor, $key, lock: true));
        });

        return response()->json($receipt, 201);
    }

    public function operation(Request $request, string $key): JsonResponse
    {
        abort_unless(preg_match(self::UUID, $key) === 1, 404);
        $receipt = $this->sessions->withLockedActor($request, function (User $actor) use ($key): array {
            $this->authorizeCase($actor);

            return $this->encode($this->visibleReceipt($actor, $key));
        });

        return response()->json($receipt);
    }

    private function authorizeCase(User $actor): void
    {
        abort_unless(config('mobile.portal_incident_cases') === true, 404);
        abort_unless(EnsureClientPortalAccess::allows($actor), 403);
        abort_unless(EnsureClientPortalSelfService::allowsClient($actor->client), 404);
        abort_unless($this->access->canOpenPortalIncidentCase($actor), 403);
    }

    private function visibleReceipt(User $actor, string $key, bool $lock = false): object
    {
        $saved = DB::table(self::RECEIPTS.' as receipts')
            ->join('portal_cases as cases', 'cases.public_id', '=', 'receipts.case_public_id')
            ->where('receipts.operation_key', $key)->where('receipts.actor_id', $actor->id)
            ->where('receipts.client_id', $actor->client_id)->whereNotNull('receipts.completed_at')
            ->whereColumn('cases.client_id', 'receipts.client_id')->whereColumn('cases.opened_by', 'receipts.actor_id')
            ->where('cases.category', PortalCase::CATEGORY_INCIDENT)->whereNull('cases.return_public_id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->first('receipts.*');
        abort_unless($saved, 404);

        return $saved;
    }

    private function encode(object $saved): array
    {
        return [
            'key' => $saved->operation_key,
            'operation' => 'portal.incident-case.create',
            'state' => 'completed',
            'subjectId' => $saved->case_public_id,
            'correlationId' => $saved->correlation_id,
            'recordedAt' => CarbonImmutable::parse($saved->completed_at, config('app.timezone'))->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
