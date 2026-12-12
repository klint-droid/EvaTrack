<?php

namespace App\Domains\ResourceRequests\Requests;

use App\Domains\EvacuationCenters\Models\EvacuationCenter;
use App\Domains\ResourceRequests\Models\ResourceRequestType;
use Illuminate\Foundation\Http\FormRequest;

class StoreResourceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'evacuation_center_id' => [
                'nullable',
                function ($attribute, $value, $fail) {
                    if ($value && !EvacuationCenter::where('evacuation_center_id', $value)->exists()) {
                        $fail('Evacuation center does not exist.');
                    }
                }
            ],
            'resource_type_id' => [
                'nullable',
                'integer',
                function ($attribute, $value, $fail) {
                    if ($value !== null && $value !== '') {
                        $type = ResourceRequestType::find((int) $value);
                        if (!$type) {
                            $fail('Selected resource request type does not exist.');
                            return;
                        }
                        if ($type->type_key === ResourceRequestType::OTHER_KEY && trim((string) $this->input('resource_type', '')) === '') {
                            $fail('Please specify a custom resource type name when selecting Other.');
                        }
                    }
                },
            ],
            'resource_type'    => 'required_without:resource_type_id|nullable|string|max:100',
            'category'         => 'nullable|string|in:resource,personnel,vehicle',
            'request_type'     => 'nullable|string|in:resource,personnel,vehicle',
            'request_category' => 'nullable|string|in:resource,personnel,vehicle',
            'quantity'         => 'required|integer|min:1|max:100000',
            'description'      => 'nullable|string',
        ];
    }
}
