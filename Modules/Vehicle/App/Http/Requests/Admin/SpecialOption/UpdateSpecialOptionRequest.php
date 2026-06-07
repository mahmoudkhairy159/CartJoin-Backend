<?php

namespace Modules\Vehicle\App\Http\Requests\Admin\SpecialOption;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class UpdateSpecialOptionRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->normalizeNullableDescriptions();
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $rules = [
            'status' => ['nullable', 'in:0,1'],
            'order' => ['nullable', 'integer', 'min:0'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,svg,webp', 'max:5048'],
        ];

        $supportedLocales = core()->getSupportedLanguagesKeys();

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.title'] = [
                'required',
                'string',
                'max:255',
            ];
            $rules[$locale.'.description'] = [
                'sometimes',
                'nullable',
                'string',
                'max:5000',
            ];
            $rules[$locale.'.slug'] = [
                'nullable',
                'string',
                'max:255',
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

    private function normalizeNullableDescriptions(): void
    {
        $merge = [];

        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $nestedKey = "{$locale}.description";
            $flatKey = "description_{$locale}";

            if ($this->has($flatKey)) {
                $value = trim((string) $this->input($flatKey));
                $merge[$nestedKey] = $value === '' ? null : $value;

                continue;
            }

            if ($this->has($nestedKey) && trim((string) $this->input($nestedKey)) === '') {
                $merge[$nestedKey] = null;
            }
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }
}
