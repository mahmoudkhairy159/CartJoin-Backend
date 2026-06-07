<?php

namespace Modules\Vehicle\App\Http\Requests\Admin\VehicleModelType;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class StoreVehicleModelTypeRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {

        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.title'] = [
                'required',
                'string',
                'max:255',
                // Rule::unique('vehicle_model_type_translations', 'title')
                //     ->where('locale', $locale)

            ];
            $rules[$locale.'.description'] = [
                'nullable',
                'string',
                'max:5000',
            ];

        }
        $rules['status'] = ['required', 'in:0,1'];
        $rules['order'] = ['required', 'integer', 'min:0'];
        $rules['vehicle_brand_id'] = ['required', 'exists:vehicle_brands,id'];
        $rules['vehicle_model_id'] = ['required', 'exists:vehicle_models,id'];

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
