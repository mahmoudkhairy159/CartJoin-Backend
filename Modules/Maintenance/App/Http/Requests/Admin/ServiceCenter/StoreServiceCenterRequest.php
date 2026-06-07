<?php

namespace Modules\Maintenance\App\Http\Requests\Admin\ServiceCenter;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreServiceCenterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // Could be enhanced in the future to add authorization logic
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
            $rules[$locale . '.title'] = [
                'required',
                'string',
                'max:255',
            ];
        }

        // Main validation rules for the service center
        $rules = array_merge($rules, [
            'is_periodic' => [
                'required',
                'boolean',
            ],
            'is_critical' => [
                'required',
                'boolean',
            ],
            'status' => [
                'required',
                'in:0,1',
            ],
            'state_id' => [
                'required',
                'integer',
                'exists:states,id',
            ],
            'city_id' => [
                'required',
                'integer',
                'exists:cities,id',
            ],
            'address' => [
                'required',
                'string',
                'min:5',
                'max:255',
            ],
            'latitude' => [
                'required',
                'numeric',
                'between:-90,90',
            ],
            'longitude' => [
                'required',
                'numeric',
                'between:-180,180',
            ],
            // Optional enhancement: Support uploading a service center image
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
            'is_periodic' => __('maintenance::app.fields.is_periodic'),
            'is_critical' => __('maintenance::app.fields.is_critical'),
            'status' => __('maintenance::app.fields.status'),
            'state_id' => __('maintenance::app.fields.area'), // Area = State in this context
            'city_id' => __('maintenance::app.fields.area'),
            'address' => __('maintenance::app.fields.address'),
            'latitude' => __('maintenance::app.fields.latitude'),
            'longitude' => __('maintenance::app.fields.longitude'),
            'image' => __('Image'),
        ];

        // Add translatable title keys for each language for better UX
        $supportedLocales = core()->getSupportedLanguagesKeys();
        foreach ($supportedLocales as $locale) {
            $attributes["title.$locale"] = __('maintenance::app.fields.title') . " ($locale)";
        }

        return $attributes;
    }

    /**
     * Get custom validation messages.
     */
    public function messages(): array
    {
        return [
            'service_types.required' => __('maintenance::app.validation.at_least_one_service_type_required'),
        ];
    }

    /**
     * Configure the validator instance with custom rules.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $isPeriodic = $this->boolean('is_periodic', false);
            $isCritical = $this->boolean('is_critical', false);

            if (!$isPeriodic && !$isCritical) {
                $validator->errors()->add('service_types', __('maintenance::app.validation.at_least_one_service_type_required'));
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
