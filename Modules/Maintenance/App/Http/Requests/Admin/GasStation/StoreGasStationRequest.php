<?php

namespace Modules\Maintenance\App\Http\Requests\Admin\GasStation;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreGasStationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        // Translation fields validation
        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.title'] = [
                'required',
                'string',
                'max:255',
            ];
        }

        // Main validation rules for the gas station
        $rules = array_merge($rules, [
            'is_petrol' => [
                'required',
                'boolean',
            ],
            'is_gas' => [
                'required',
                'boolean',
            ],
            'status' => [
                'required',
                'in:0,1',
            ],
            'state_id' => [
                'nullable',
                'integer',
                'exists:states,id',
            ],
            'city_id' => [
                'nullable',
                'integer',
                'exists:cities,id',
            ],
            'address' => [
                'nullable',
                'string',
                'min:5',
                'max:255',
            ],
            'latitude' => [
                'nullable',
                'numeric',
                'between:-90,90',
            ],
            'longitude' => [
                'nullable',
                'numeric',
                'between:-180,180',
            ],
            'fuel_brand_id' => [
                'required',
                'integer',
                'exists:fuel_brands,id',
            ],
            // Optional: Support uploading a gas station image
            'image' => [
                'sometimes',
                'image',
                'mimes:jpeg,png,jpg,svg',
                'max:15000',
            ],
        ]);

        return $rules;
    }

    /**
     * Get custom attribute names for errors.
     */
    public function attributes(): array
    {
        $attributes = [
            'title' => __('maintenance::app.fields.title'),
            'is_petrol' => __('maintenance::app.fields.is_petrol'),
            'is_gas' => __('maintenance::app.fields.is_gas'),
            'status' => __('maintenance::app.fields.status'),
            'state_id' => __('maintenance::app.fields.area'),
            'city_id' => __('maintenance::app.fields.area'),
            'address' => __('maintenance::app.fields.address'),
            'latitude' => __('maintenance::app.fields.latitude'),
            'longitude' => __('maintenance::app.fields.longitude'),
            'fuel_brand_id' => __('maintenance::app.fields.fuel_brand_id'),
            'image' => __('Image'),
        ];

        // Add translatable title keys for each language for better UX
        $supportedLocales = core()->getSupportedLanguagesKeys();
        foreach ($supportedLocales as $locale) {
            $attributes["title.$locale"] = __('maintenance::app.fields.title')." ($locale)";
        }

        return $attributes;
    }

    /**
     * Configure the validator instance with custom rules.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $isPetrol = $this->boolean('is_petrol', false);
            $isGas = $this->boolean('is_gas', false);

            if (! $isPetrol && ! $isGas) {
                $validator->errors()->add('fuel_types', __('maintenance::app.validation.at_least_one_fuel_type_required'));
            }
        });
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
