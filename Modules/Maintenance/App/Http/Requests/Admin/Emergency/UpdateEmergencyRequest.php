<?php

namespace Modules\Maintenance\App\Http\Requests\Admin\Emergency;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Modules\Maintenance\App\Enums\Emergency\SupportType;

class UpdateEmergencyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Service center assignment
            'service_center_id' => ['nullable', 'integer', 'exists:service_centers,id'],
            
            // Supporter assignment
            'replacement_driver_id' => ['nullable', 'integer', 'exists:drivers,id'],
            'replacement_vehicle_id' => ['nullable', 'integer', 'exists:vehicles,id'],
            'support_type' => ['nullable', 'integer', Rule::in(SupportType::values())],
            'support_name' => ['nullable', 'string', 'max:255'],
            'support_phone' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return [
            'service_center_id.exists' => __('maintenance::app.validation.service_center_not_found'),
            'replacement_driver_id.exists' => __('maintenance::app.validation.driver_not_found'),
            'replacement_vehicle_id.exists' => __('maintenance::app.validation.vehicle_not_found'),
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => __('maintenance::app.validation.validation_error'),
            'statusCode' => 422,
        ], 422));
    }

    /**
     * Check if service center is being assigned
     */
    public function hasServiceCenter(): bool
    {
        return $this->filled('service_center_id');
    }

    /**
     * Check if supporter is being assigned
     */
    public function hasSupporter(): bool
    {
        return $this->filled('support_type') || 
               $this->filled('replacement_driver_id') || 
               $this->filled('replacement_vehicle_id') ||
               $this->filled('support_name') ||
               $this->filled('support_phone');
    }
}

