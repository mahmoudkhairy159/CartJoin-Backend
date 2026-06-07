<?php

namespace Modules\Vehicle\App\Http\Requests\Admin\VehicleModel;

use App\Rules\PresignedOrUploadedFile;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class UpdateVehicleModelRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {

        $rules = [

            'status' => ['required', 'in:0,1'],
            'order' => ['required', 'integer', 'min:0'],
            'country_id' => ['nullable', 'exists:countries,id'],
            'vehicle_brand_id' => ['required', 'exists:vehicle_brands,id'],
            'base_image' => ['nullable', new PresignedOrUploadedFile(maxKilobytes: (int) config('vehicle.vehicle_image_size'))],
            'images' => ['nullable', 'array'],
            'images.*' => ['nullable', new PresignedOrUploadedFile(maxKilobytes: (int) config('vehicle.vehicle_image_size'))],
            'images.*.key' => ['sometimes', 'string', 'starts_with:temp/'],
            'deleted_images' => ['nullable', 'array'],
            'deleted_images.*' => ['required', 'exists:vehicle_model_images,id'],
        ];
        $supportedLocales = core()->getSupportedLanguagesKeys();

        foreach ($supportedLocales as $locale) {
            // $rules[$locale.'.title'] = [
            //     'required',
            //     'string',
            //     'max:255',
            //     Rule::unique('vehicle_model_translations', 'title')
            //         ->where('locale', $locale)
            //         ->where('vehicle_brand_id', $this->vehicle_brand_id)
            //         ->ignore(request('id'), 'vehicle_model_id'),
            // ];

            $rules[$locale.'.title'] = [
                'required',
                'string',
                'max:255',
                Rule::unique('vehicle_model_translations', 'title')
                    ->ignore(request('id'), 'vehicle_model_id') // or $this->id, or $vehicleModelTranslation->id
                    ->where(function ($query) use ($locale) {
                        $query->where('locale', $locale)
                            ->whereExists(function ($subQuery) {
                                $subQuery->select(DB::raw(1))
                                    ->from('vehicle_models')
                                    ->whereColumn('vehicle_models.id', 'vehicle_model_translations.vehicle_model_id')
                                    ->where('vehicle_models.vehicle_brand_id', $this->vehicle_brand_id);
                            });
                    }),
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
