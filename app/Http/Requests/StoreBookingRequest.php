<?php

namespace App\Http\Requests;

use App\Models\Role;
use App\Services\Bookings\BookingSubmission;
use Illuminate\Foundation\Http\FormRequest;

class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $isInternal = $this->user()?->canAccessRole(Role::ALMACEN) === true;

        return BookingSubmission::rules($isInternal);
    }
}
