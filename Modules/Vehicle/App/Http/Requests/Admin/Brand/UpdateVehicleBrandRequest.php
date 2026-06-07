<?php

namespace Modules\Vehicle\App\Http\Requests\Admin\Brand;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class UpdateVehicleBrandRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {

        $rules = [
            'status' => ['required', 'in:0,1'],
            'order' => ['required', 'integer', 'min:0'],
            'country_id' => ['required', 'exists:countries,id'],
            'logo_white' => ['nullable', 'image', 'mimes:'.config('vehicle.vehicle_brand_logo_mimes'), 'max:'.config('vehicle.vehicle_brand_logo_size')],
            'logo_black' => ['nullable', 'image', 'mimes:'.config('vehicle.vehicle_brand_logo_mimes'), 'max:'.config('vehicle.vehicle_brand_logo_size')],
        ];

        $supportedLocales = core()->getSupportedLanguagesKeys();

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.title'] = [
                'required',
                'string',
                'max:255',
                Rule::unique('vehicle_brand_translations', 'title')
                    ->where('locale', $locale)
                    ->ignore(request('id'), 'vehicle_brand_id'),
                // ->ignore($this->route('brand')->id, 'vehicle_brand_id')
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
