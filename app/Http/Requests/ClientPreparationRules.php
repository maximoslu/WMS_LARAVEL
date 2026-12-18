<?php

namespace App\Http\Requests;

use App\Services\Logistics\ClientLogisticsProfile;
use Illuminate\Validation\Rule;

final class ClientPreparationRules
{
    public static function fields(): array
    {
        return [
            'logistics_preparation' => ['sometimes', 'array:rule,allow_fractioning,max_difference_units'],
            'logistics_preparation.rule' => ['required_with:logistics_preparation', Rule::in(['legacy', ...array_keys(ClientLogisticsProfile::RULES)])],
            'logistics_preparation.allow_fractioning' => ['required_with:logistics_preparation', 'boolean'],
            'logistics_preparation.max_difference_units' => [
                'nullable', 'required_if:logistics_preparation.rule,round_up,round_down,manual', 'integer', 'between:0,2147483647',
            ],
        ];
    }
}
