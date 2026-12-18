<?php

namespace App\Services\Integrations;

use App\Http\Middleware\IntegrationLabEnabled;
use App\Models\IntegrationBuyerReturn;
use App\Models\ReturnCase;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Returns\ReturnAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class BuyerReturnReview
{
    public function __construct(private readonly ReturnAccess $access, private readonly AuditLogService $audit) {}

    public function linkExistingCase(User $reviewer, string $buyerReference, string $caseReference): void
    {
        abort_unless(IntegrationLabEnabled::enabled() && Str::isUuid($buyerReference) && Str::isUuid($caseReference), 404);

        DB::transaction(function () use ($reviewer, $buyerReference, $caseReference): void {
            $case = ReturnCase::query()->where('public_id', $caseReference)->lockForUpdate()->firstOrFail();
            $reviewer = $this->access->authorize($reviewer, $case->client_id, $case->warehouse_id, Role::ADMINISTRACION, lock: true);
            $request = IntegrationBuyerReturn::query()->where('public_id', $buyerReference)
                ->where('dispatch_id', $case->goods_dispatch_id)
                ->whereHas('dispatch', fn ($query) => $query->where('client_id', $case->client_id))
                ->lockForUpdate()->firstOrFail();
            if ((int) $request->return_case_id === $case->id) {
                return;
            }
            abort_if($request->return_case_id !== null
                || IntegrationBuyerReturn::query()->where('return_case_id', $case->id)->exists(), 409);

            $request->forceFill(['return_case_id' => $case->id])->save();
            $this->audit->record(
                event: 'integration_buyer_return_linked', module: 'integrations',
                description: 'Solicitud del comprador vinculada a un expediente de devolución existente.',
                auditable: $request, subject: $case, user: $reviewer, clientId: $case->client_id,
            );
        }, 3);
    }
}
