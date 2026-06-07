<?php

namespace Modules\Maintenance\App\Http\Requests\Admin\FuelBrand;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class UpdateFuelBrandRequest extends FormRequest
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
            $rules[$locale.'.description'] = [
                'nullable',
                'string',
                'max:1000',
            ];
        }

        // Main validation rules for the fuel brand
        $rules = array_merge($rules, [
            'status' => [
                'required',
                'in:0,1',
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
            'description' => __('maintenance::app.fields.description'),
            'status' => __('maintenance::app.fields.status'),
        ];

        // Add translatable keys for each language for better UX
        $supportedLocales = core()->getSupportedLanguagesKeys();
        foreach ($supportedLocales as $locale) {
            $attributes["title.$locale"] = __('maintenance::app.fields.title')." ($locale)";
            $attributes["description.$locale"] = __('maintenance::app.fields.description')." ($locale)";
        }

        return $attributes;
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

