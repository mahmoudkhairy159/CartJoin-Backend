<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\Http\Requests\Driver\ServiceRoute;

use App\Rules\PresignedOrUploadedFile;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\Maintenance\App\Enums\ServiceRoute\ServiceRouteTypeEnum;
use Modules\Maintenance\App\Models\ServiceRoute;

class EndServiceRouteRequest extends FormRequest
{
    /**
     * The service route instance.
     */
    protected ?ServiceRoute $serviceRoute = null;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the service route from the database.
     */
    protected function getServiceRoute(): ?ServiceRoute
    {
        if ($this->serviceRoute === null) {
            $routeId = $this->route('id');
            if ($routeId) {
                $this->serviceRoute = ServiceRoute::find($routeId);
            }
        }

        return $this->serviceRoute;
    }

    /**
     * Get the service route type.
     */
    protected function getServiceRouteType(): ?ServiceRouteTypeEnum
    {
        $route = $this->getServiceRoute();

        return $route?->type;
    }

    public function rules(): array
    {
        $routeType = $this->getServiceRouteType();
        $isFuelType = $routeType === ServiceRouteTypeEnum::FUEL;

        $imageRule = new PresignedOrUploadedFile(maxKilobytes: 15000, tempDirectory: ServiceRoute::FILES_DIRECTORY);

        return [
            'end_kilometers' => ['required', 'integer', 'min:0'],
            'end_fuel_level' => ['nullable', 'integer', 'min:0', 'max:100'],
            'end_odometer_image' => ['required', $imageRule],
            'fuel_receipt_image' => [
                $isFuelType ? 'required' : 'nullable',
                $imageRule,
            ],
            'gas_pump_image' => [
                $isFuelType ? 'required' : 'nullable',
                $imageRule,
            ],
            'notes' => ['nullable', 'string'],
        ];
    }

    /**
     * Handle a failed validation attempt.
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => __('maintenance::app.validation.validation_error'),
            'statusCode' => 422,
        ], 422));
    }
}
