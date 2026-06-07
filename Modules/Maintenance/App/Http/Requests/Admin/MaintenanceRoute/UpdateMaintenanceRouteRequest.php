<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\Http\Requests\Admin\MaintenanceRoute;

use Carbon\Carbon;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Modules\Core\App\Scheduling\ScheduleConflictIgnore;
use Modules\Driver\App\Rules\AvailableDriverRule;
use Modules\Maintenance\App\Enums\MaintenanceRoute\MaintenanceRouteStatusEnum;
use Modules\Maintenance\App\Enums\ServiceCenter\ServiceType;
use Modules\Maintenance\App\Models\MaintenanceRoute;
use Modules\Vehicle\App\Rules\AvailableVehicleRule;

class UpdateMaintenanceRouteRequest extends FormRequest
{
    private ?int $currentMaintenanceRouteId = null;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->resolveAndMergeCurrentMaintenanceRouteId();
        $maintenanceRoute = $this->resolveMaintenanceRoute();
        $type = (int) ($this->input('type') ?? $maintenanceRoute?->type?->value ?? 0);

        if ($type !== ServiceType::CRITICAL->value || $this->filled('scheduled_maintenance_time')) {
            return;
        }

        $scheduledTime = $maintenanceRoute?->scheduled_maintenance_time;

        $this->merge([
            'scheduled_maintenance_time' => $scheduledTime instanceof \DateTimeInterface
                ? Carbon::instance($scheduledTime)->utc()->toIso8601String()
                : ($scheduledTime ?: now()->utc()->toIso8601String()),
        ]);
    }

    public function rules(): array
    {
        $maintenanceRoute = $this->resolveMaintenanceRoute();
        $ignore = $maintenanceRoute !== null
            ? new ScheduleConflictIgnore(maintenanceRouteId: $maintenanceRoute->id)
            : null;

        return [
            'type' => [
                'required',
                'integer',
                Rule::in(ServiceType::values()),
            ],
            'driver_id' => [
                'required',
                'integer',
                'exists:drivers,id',
                new AvailableDriverRule(
                    $this->input('scheduled_maintenance_time'),
                    $this->input('scheduled_maintenance_time'),
                    $ignore
                ),
            ],
            'vehicle_id' => [
                'required',
                'integer',
                'exists:vehicles,id',
                new AvailableVehicleRule(
                    $this->input('scheduled_maintenance_time'),
                    $this->input('scheduled_maintenance_time'),
                    $ignore
                ),
            ],
            'service_center_id' => ['required', 'integer', 'exists:service_centers,id'],
            'status' => [
                'required',
                'integer',
                Rule::in(MaintenanceRouteStatusEnum::values()),
            ],
            'scheduled_maintenance_time' => ['required_if:type,'.ServiceType::PERIODIC->value],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    private function resolveMaintenanceRoute(): ?MaintenanceRoute
    {
        $routeId = $this->currentMaintenanceRouteId;

        if ($routeId === null || $routeId <= 0) {
            return null;
        }

        return MaintenanceRoute::query()->find($routeId);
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
