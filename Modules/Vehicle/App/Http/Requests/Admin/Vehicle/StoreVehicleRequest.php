<?php

namespace Modules\Vehicle\App\Http\Requests\Admin\Vehicle;

use App\Rules\PresignedOrUploadedFile;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Modules\Vehicle\App\Enums\FuelTypeEnum;
use Modules\Vehicle\App\Enums\GearBoxEnum;
use Modules\Vehicle\App\Enums\VehicleBodyTypeEnum;
use Modules\Vehicle\App\Enums\VehicleStatusEnum;

class StoreVehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = [
            // vehicle_brand_id is brand, vehicle_model_id is model, vehicle_model_type_id is type, year is year
            'vehicle_brand_id' => [
                'nullable',
                'exists:vehicle_brands,id',
            ],
            'vehicle_model_id' => [
                'required',
                'exists:vehicle_models,id',
            ],
            'vehicle_model_type_id' => [
                'required',
                'exists:vehicle_model_types,id',
            ],
            'country_id' => [
                'nullable',
                'exists:countries,id',
            ],
            'year' => [
                'required',
                'integer',
                'min:1990',
                'max:'.(date('Y') + 1),
            ],
            'capacity' => [
                'required',
                'integer',
                'min:1',
            ],
            'driver_id' => [
                'nullable',
                'exists:drivers,id',
            ],
            'status' => [
                'required',
                Rule::in(VehicleStatusEnum::values()),
            ],
            'is_owned' => [
                'required',
                'integer',
                'in:0,1',
            ],
            'gearbox' => [
                'required',
                Rule::in(GearBoxEnum::values()),
            ],
            'fuel_type' => [
                'required',
                Rule::in(FuelTypeEnum::values()),
            ],
            'body_type' => [
                'required',
                Rule::in(VehicleBodyTypeEnum::values()),
            ],
            'current_mileage' => [
                'required',
                'integer',
                'min:0',
            ],
            'plate_number' => [
                'required',
                'string',
                // 'regex:/^[A-Za-z\x{0600}-\x{06FF}]{3}-\d{3,5}$/u',
                'unique:vehicles,plate_number',
            ],
            'base_image' => [
                'nullable',
                new PresignedOrUploadedFile(maxKilobytes: 2048),
            ],
            'images' => ['nullable', 'array'],
            'images.*' => ['nullable', new PresignedOrUploadedFile(maxKilobytes: 2048)],
            'images.*.key' => ['sometimes', 'string', 'starts_with:temp/'],
            'insurance_expiry' => [
                'required',
                'date',
                'after:today',
            ],
            'registration_expiry' => [
                'required',
                'date',
                'after:today',
            ],

            'special_options' => [
                'nullable',
                'array',
            ],
            'special_options.*' => [
                'nullable',
                'integer',
                'exists:special_options,id',
            ],

        ];

        return $rules;
    }

    public function messages()
    {
        $messages = [
            'vehicle_brand_id.unique' => __('vehicle::app.vehicles.vehicle-exists-error-message'),
        ];

        return $messages;
    }

    /**
     * Handle a failed validation attempt.
     *
     * @return void
     *
     * @throws \Illuminate\Http\Exceptions\HttpResponseException
     */
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => __('app.validation-error-message'),
            'statusCode' => 422,
        ], 422));
    }
}
