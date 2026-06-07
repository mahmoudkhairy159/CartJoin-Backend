<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\Http\Requests\Admin\MaintenanceRoute;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\Core\App\Scheduling\ScheduleConflictIgnore;
use Modules\Maintenance\App\Models\MaintenanceRoute;
use Modules\Vehicle\App\Rules\AvailableVehicleRule;

class AcceptMaintenanceRouteRequest extends FormRequest
{
    private ?int $currentMaintenanceRouteId = null;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->resolveAndMergeCurrentMaintenanceRouteId();
    }

    public function rules(): array
    {
        $maintenanceRoute = $this->currentMaintenanceRouteId !== null
            ? MaintenanceRoute::query()->find($this->currentMaintenanceRouteId)
            : null;

        $vehicleRule = $maintenanceRoute !== null
            && $maintenanceRoute->scheduled_maintenance_time !== null
            ? [
                'nullable',
                'integer',
                'exists:vehicles,id',
                new AvailableVehicleRule(
                    $maintenanceRoute->scheduled_maintenance_time,
                    $maintenanceRoute->scheduled_maintenance_time,
                    new ScheduleConflictIgnore(maintenanceRouteId: $maintenanceRoute->id)
                ),
            ]
            : ['nullable', 'integer', 'exists:vehicles,id'];

        return [
            'service_center_id' => ['required', 'integer', 'exists:service_centers,id'],
            'vehicle_id' => $vehicleRule,
            'notes' => ['nullable', 'string'],
        ];
    }

    private function resolveAndMergeCurrentMaintenanceRouteId(): void
    {
        $routeParam = $this->route('maintenance_route') ?? $this->route('maintenanceRoute') ?? $this->route('id');

        if (is_object($routeParam) && method_exists($routeParam, 'getKey')) {
            $routeId = (int) $routeParam->getKey();
        } else {
            $routeId = (int) ($routeParam ?? 0);
        }

        $this->currentMaintenanceRouteId = $routeId > 0 ? $routeId : null;

        if ($this->currentMaintenanceRouteId !== null) {
            $this->merge([
                'maintenance_route_id' => $this->currentMaintenanceRouteId,
                '_current_maintenance_route_id' => $this->currentMaintenanceRouteId,
            ]);
        }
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
