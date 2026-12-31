<?php

namespace App\Http\Requests;

use App\Services\Mobile\MobileAccess;

final class StoreMobilePortalDraftRequest extends StoreMerchandiseRequestRequest
{
    protected function prepareForValidation(): void
    {
        abort_unless(config('mobile.portal_drafts') === true, 404);
        abort_unless(array_diff(array_keys($this->json()->all()), [
            'lines', 'notes', 'service_level', 'camion_propio', 'delivery_address_override', 'delivery_address_text',
        ]) === [], 422);
        abort_if(is_array($this->input('lines')) && count($this->input('lines')) > 50, 422);
        $this->merge(['submit_action' => 'draft']);

        parent::prepareForValidation();
    }

    public function authorize(): bool
    {
        return $this->user() !== null && app(MobileAccess::class)->portalOwner($this->user());
    }
}
