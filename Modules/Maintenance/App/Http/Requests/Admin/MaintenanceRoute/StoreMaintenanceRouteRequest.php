<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\Http\Requests\Admin\MaintenanceRoute;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Modules\Driver\App\Rules\AvailableDriverRule;
use Modules\Maintenance\App\Enums\MaintenanceRoute\MaintenanceRouteStatusEnum;
use Modules\Maintenance\App\Enums\ServiceCenter\ServiceType;
use Modules\Vehicle\App\Rules\AvailableVehicleRule;

class StoreMaintenanceRouteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ((int) $this->input('type') !== ServiceType::CRITICAL->value || $this->filled('scheduled_maintenance_time')) {
            return;
        }

        $this->merge([
            'scheduled_maintenance_time' => now()->utc()->toIso8601String(),
        ]);
    }

    public function rules(): array
    {
        return [
            'type' => [
                'required',
                'integer',
                Rule::in(ServiceType::values()),
            ],
            'driver_id' => ['required', 'integer', 'exists:drivers,id', new AvailableDriverRule($this->input('scheduled_maintenance_time'))],
            'vehicle_id' => ['required', 'integer', 'exists:vehicles,id', new AvailableVehicleRule($this->input('scheduled_maintenance_time'))],
            'service_center_id' => ['required', 'integer', 'exists:service_centers,id'],
            'status' => [
                'nullable',
                'integer',
                Rule::in(MaintenanceRouteStatusEnum::values()),
            ],
            'scheduled_maintenance_time' => ['required_if:type,'.ServiceType::PERIODIC->value],
            'notes' => ['nullable', 'string', 'max:1000'],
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
}
