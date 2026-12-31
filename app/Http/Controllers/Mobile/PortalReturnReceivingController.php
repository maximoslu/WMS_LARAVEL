<?php

namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Mobile\MobileAccess;
use App\Services\Mobile\MobilePortalReturnReceiving;
use App\Services\Mobile\MobileSessionService;
use App\Support\Mobile\MobileProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use JsonException;

final class PortalReturnReceivingController
{
    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    private const OBSERVATION_FIELDS = [
        'lot' => 'lot',
        'expiryDate' => 'expiry_date',
        'bestBeforeDate' => 'best_before_date',
        'expiryUnknown' => 'expiry_unknown',
        'bestBeforeUnknown' => 'best_before_unknown',
        'serials' => 'serials',
        'originalLabel' => 'original_label',
        'unitsPerPallet' => 'units_per_pallet',
        'palletCount' => 'pallet_count',
        'peakQuantities' => 'peak_quantities',
    ];

    public function __construct(
        private readonly MobileSessionService $sessions,
        private readonly MobileAccess $mobile,
        private readonly MobilePortalReturnReceiving $receiving,
    ) {}

    public function index(Request $request, bool $inspection = false): JsonResponse
    {
        $actor = $inspection ? $this->inspectionQueueActor($request->user()) : $this->actor($request->user());
        $id = ['required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'];
        $input = Validator::make($request->query(), [
            'clientId' => $id, 'warehouseId' => $id,
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ])->validate();

        return response()->json($this->receiving->page(
            $actor, (int) $input['clientId'], (int) $input['warehouseId'],
            (int) ($input['page'] ?? 1), (int) ($input['limit'] ?? 25), $inspection,
        ));
    }

    public function store(Request $request, string $case, int $line): JsonResponse
    {
        $this->actor($request->user());
        abort_unless(strtolower($case) === $case, 404);
        $key = $this->operationKey($request);
        abort_if(strlen($request->getContent()) > 8192, 413);
        abort_unless($request->isJson(), 422);
        $body = $request->json()->all();
        if (is_string($body['reason'] ?? null)) {
            $body['reason'] = trim($body['reason']);
        }
        $input = Validator::make(['body' => $body], [
            'body' => ['required', 'array:precondition,receivedUnits,reason'],
            'body.precondition' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'body.receivedUnits' => ['required', 'integer:strict', 'min:0', 'max:2147483647'],
            'body.reason' => ['required', 'string', 'max:1000', 'regex:/[^\p{Z}\s]/u'],
        ])->validate()['body'];

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->receiving->receive(
            $this->actor($actor), $case, $line, $key, $input['precondition'], $input['receivedUnits'], $input['reason'],
        )));
    }

    public function inspect(Request $request, string $case, int $line): JsonResponse
    {
        $this->actor($request->user(), inspection: true);
        abort_unless(strtolower($case) === $case, 404);
        $key = $this->operationKey($request);
        abort_if(strlen($request->getContent()) > 32768, 413);
        abort_unless($request->isJson(), 422);

        $input = $this->inspectionMetadata($request->json()->all());
        $observations = $this->observations($input);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->receiving->inspect(
            $this->actor($actor, inspection: true), $case, $line, $key, $input['precondition'], $input['reason'], $observations,
        )));
    }

    public function inspectWithEvidence(Request $request, string $case, int $line): JsonResponse
    {
        $this->evidenceActor($request->user());
        abort_unless(strtolower($case) === $case, 404);
        $key = $this->operationKey($request);
        $mediaType = strtolower(trim(explode(';', $request->header('Content-Type', ''), 2)[0]));
        abort_unless($mediaType === 'multipart/form-data', 415);

        $parts = Validator::make(['multipart' => $request->request->all() + $request->allFiles()], [
            'multipart' => ['required', 'array:metadata,evidence'],
            'multipart.metadata' => ['required', 'string'],
            'multipart.evidence' => ['required', 'file', 'mimes:jpeg,png,pdf', 'mimetypes:image/jpeg,image/png,application/pdf', 'max:10240'],
        ])->validate()['multipart'];
        abort_if(strlen($parts['metadata']) > 32768, 413);
        try {
            $metadata = json_decode($parts['metadata'], flags: JSON_THROW_ON_ERROR, depth: 8);
        } catch (JsonException) {
            throw ValidationException::withMessages(['metadata' => 'Introduce un objeto JSON válido.']);
        }
        if (! is_object($metadata)) {
            throw ValidationException::withMessages(['metadata' => 'Introduce un objeto JSON válido.']);
        }

        $input = $this->inspectionMetadata((array) $metadata, evidence: true);
        $observations = ['classification' => $input['classification']] + $this->observations($input);
        $file = $parts['evidence'];
        $filename = $file->getRealPath();
        abort_unless(is_string($filename), 422);
        $digest = hash_file('sha256', $filename);
        abort_unless(is_string($digest), 422);

        $ownsTransaction = DB::transactionLevel() === 0 && ! DB::connection()->getPdo()->inTransaction();
        $pendingFiles = [];
        $attemptFile = null;
        try {
            $receipt = $this->sessions->withLockedActor($request, function (User $actor) use (
                $case, $line, $key, $input, $observations, $file, $digest, &$pendingFiles, &$attemptFile,
            ): array {
                $attemptFile = null;

                return $this->receiving->inspectWithEvidence(
                    $this->evidenceActor($actor), $case, $line, $key, $input['precondition'], $input['reason'], $observations, $file, $digest,
                    static function (string $path) use (&$pendingFiles, &$attemptFile): void {
                        $pendingFiles[$path] = $path;
                        $attemptFile = $path;
                    },
                );
            });
            if ($attemptFile !== null) {
                unset($pendingFiles[$attemptFile]);
            }

            return response()->json($receipt);
        } finally {
            $this->receiving->discardUncommittedEvidence($line, array_values($pendingFiles), $ownsTransaction);
        }
    }

    public function evidenceOperation(Request $request, string $case, int $line, string $key): JsonResponse
    {
        $this->evidenceActor($request->user());
        abort_unless(strtolower($case) === $case && preg_match(self::UUID_V4, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->receiving->operation(
            $this->evidenceActor($actor), $case, $line, $key, MobilePortalReturnReceiving::INSPECT_EVIDENCE,
        )));
    }

    public function operation(Request $request, string $case, int $line, string $key, bool $inspection = false): JsonResponse
    {
        $this->actor($request->user(), $inspection);
        abort_unless(strtolower($case) === $case && preg_match(self::UUID_V4, $key) === 1, 404);

        return response()->json($this->sessions->withLockedActor($request, fn (User $actor): array => $this->receiving->operation(
            $this->actor($actor, $inspection), $case, $line, $key,
            $inspection ? MobilePortalReturnReceiving::INSPECT : MobilePortalReturnReceiving::OPERATION,
        )));
    }

    private function operationKey(Request $request): string
    {
        $key = $request->header('Idempotency-Key');
        if ($key === null || preg_match(self::UUID_V4, $key) !== 1) {
            throw new MobileProblem(422, 'invalid_idempotency_key');
        }

        return $key;
    }

    private function inspectionMetadata(array $body, bool $evidence = false): array
    {
        if (is_string($body['reason'] ?? null)) {
            $body['reason'] = trim($body['reason']);
        }
        $amount = ['nullable', 'integer:strict', 'min:0', 'max:2147483647'];
        $fields = ['precondition', 'reason', ...array_keys(self::OBSERVATION_FIELDS)];
        if ($evidence) {
            $fields[] = 'classification';
        }

        $rules = [
            'body' => ['required', 'array:'.implode(',', $fields)],
            'body.precondition' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'body.reason' => ['required', 'string', 'max:1000', 'regex:/[^\p{Z}\s]/u'],
            'body.lot' => ['nullable', 'string', 'max:120'],
            'body.expiryDate' => ['nullable', 'date_format:Y-m-d'],
            'body.bestBeforeDate' => ['nullable', 'date_format:Y-m-d'],
            'body.expiryUnknown' => ['nullable', 'boolean:strict'],
            'body.bestBeforeUnknown' => ['nullable', 'boolean:strict'],
            'body.serials' => ['nullable', 'string', 'max:20000'],
            'body.originalLabel' => ['nullable', 'string', 'max:191'],
            'body.unitsPerPallet' => $amount,
            'body.palletCount' => $amount,
            'body.peakQuantities' => ['nullable', 'string', 'max:240'],
        ];
        if ($evidence) {
            $rules['body.classification'] = ['required', 'string', Rule::in(MobilePortalReturnReceiving::EVIDENCE_CLASSIFICATIONS)];
        }

        return Validator::make(['body' => $body], $rules)->validate()['body'];
    }

    private function observations(array $input): array
    {
        $observations = [];
        foreach (self::OBSERVATION_FIELDS as $apiName => $wmsName) {
            if (isset($input[$apiName])) {
                $observations[$wmsName] = $input[$apiName];
            }
        }

        return $observations;
    }

    private function inspectionQueueActor(User $actor): User
    {
        abort_unless(config('mobile.variant') === 'grouped'
            && (config('mobile.return_inspection') === true || config('mobile.return_inspection_evidence') === true), 404);
        abort_unless($this->mobile->canRecordPortalReturnInspection($actor) || $this->mobile->canRecordPortalReturnInspectionEvidence($actor), 403);

        return $actor;
    }

    private function evidenceActor(User $actor): User
    {
        abort_unless(config('mobile.variant') === 'grouped' && config('mobile.return_inspection_evidence') === true, 404);
        abort_unless($this->mobile->canRecordPortalReturnInspectionEvidence($actor), 403);

        return $actor;
    }

    private function actor(User $actor, bool $inspection = false): User
    {
        abort_unless(config('mobile.variant') === 'grouped' && config($inspection ? 'mobile.return_inspection' : 'mobile.return_receiving') === true, 404);
        abort_unless($inspection ? $this->mobile->canRecordPortalReturnInspection($actor) : $this->mobile->canRecordPortalReturnReceiving($actor), 403);

        return $actor;
    }
}
