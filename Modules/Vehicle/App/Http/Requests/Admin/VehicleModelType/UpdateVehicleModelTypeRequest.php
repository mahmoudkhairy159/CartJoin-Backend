<?php

namespace Modules\Vehicle\App\Http\Requests\Admin\VehicleModelType;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class UpdateVehicleModelTypeRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {

        $rules = [
            'status' => ['required', 'in:0,1'],
            'order' => ['required', 'integer', 'min:0'],
            'vehicle_brand_id' => ['required', 'exists:vehicle_brands,id'],
            'vehicle_model_id' => ['required', 'exists:vehicle_models,id'],
        ];

        $supportedLocales = core()->getSupportedLanguagesKeys();

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.title'] = [
                'required',
                'string',
                'max:255',
                // Rule::unique('vehicle_model_type_translations', 'title')
                //     ->where('locale', $locale)
                //     ->ignore(request('id'), 'vehicle_model_type_id')
            ];
            $rules[$locale.'.description'] = [
                'nullable',
                'string',
                'max:5000',
            ];
        }

        return $rules;
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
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
            'message' => 'Validation Error',
            'statusCode' => 422,
        ], 422));
    }
}
