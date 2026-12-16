<?php

namespace App\Http\Requests;

use App\Services\Locations\Eligibility\LocationAccreditation;
use App\Services\Locations\LocationCatalogService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateLocationCapacityRequest extends FormRequest
{
    public function authorize(LocationAccreditation $accreditation): bool
    {
        abort_unless($accreditation->canConfigure($this->user(), $this->route('location')->warehouse), 404);

        return true;
    }

    public function rules(): array
    {
        $rules = ['version' => ['required', 'integer', 'min:0', 'max:4294967294'], 'facts' => ['required', 'array:'.implode(',', array_keys(LocationAccreditation::FIELDS))]];

        foreach (array_keys(LocationAccreditation::FIELDS) as $field) {
            $base = "facts.{$field}";
            $states = ['pending', 'accredited'];
            if (LocationAccreditation::allowsNotApplicable($field)) {
                $states[] = 'not_applicable';
            }

            $required = "required_if:{$base}.status,accredited";
            $rules[$base] = ['required', 'array:status,value,source,date'];
            $rules[$base.'.status'] = ['required', Rule::in($states)];
            $rules[$base.'.source'] = ["required_unless:{$base}.status,pending", 'nullable', 'string', 'max:255'];
            $rules[$base.'.date'] = ["required_unless:{$base}.status,pending", 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'];

            $value = $base.'.value';
            $rules[$value] = match ($field) {
                'type' => [$required, 'nullable', Rule::in(array_keys(app(LocationCatalogService::class)->typeOptions()))],
                'use' => [$required, 'nullable', Rule::in(array_keys(LocationAccreditation::USE_OPTIONS))],
                'dimensions' => [$required, 'nullable', 'array:length_mm,width_mm,height_mm,orientation'],
                'families' => [$required, 'nullable', 'string', 'max:255', 'regex:/^(?:\*|[\pL\pN._-]+(?:\s*,\s*[\pL\pN._-]+)*)$/uD'],
                'clients' => [$required, 'nullable', 'string', 'max:255', 'regex:/^[1-9][0-9]{0,9}(?:\s*,\s*[1-9][0-9]{0,9})*$/D'],
                default => [$required, 'nullable', 'integer', 'min:0', 'max:9007199254740991'],
            };
            if ($field === 'dimensions') {
                foreach (['length_mm', 'width_mm', 'height_mm'] as $axis) {
                    $rules[$value.'.'.$axis] = [$required, 'nullable', 'integer', 'min:1', 'max:9007199254740991'];
                }
                $rules[$value.'.orientation'] = [$required, 'nullable', Rule::in(array_keys(LocationAccreditation::ORIENTATIONS))];
            }
        }

        return $rules;
    }

    public function facts(): array
    {
        $result = [];
        foreach ($this->validated('facts') as $field => $data) {
            $fact = ['status' => $data['status']];
            if ($data['status'] !== 'pending') {
                $fact += ['source' => $data['source'], 'date' => $data['date']];
            }

            if ($data['status'] === 'accredited') {
                $value = $data['value'];
                $fact['value'] = match ($field) {
                    'type', 'use' => $value,
                    'families' => $this->list($value),
                    'clients' => array_map('intval', $this->list($value)),
                    'dimensions' => [
                        'length_mm' => (int) $value['length_mm'],
                        'width_mm' => (int) $value['width_mm'],
                        'height_mm' => (int) $value['height_mm'],
                        'orientation' => $value['orientation'],
                    ],
                    default => (int) $value,
                };
            }

            $result[$field] = $fact;
        }

        return $result;
    }

    private function list(string $value): array
    {
        $values = array_unique(array_map('trim', explode(',', $value)));
        sort($values, SORT_STRING);

        return $values;
    }
}
