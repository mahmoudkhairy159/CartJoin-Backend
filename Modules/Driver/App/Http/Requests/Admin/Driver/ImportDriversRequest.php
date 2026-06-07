<?php

declare(strict_types=1);

namespace Modules\Driver\App\Http\Requests\Admin\Driver;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class ImportDriversRequest extends FormRequest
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
        return [
            'file' => [
                'required',
                'file',
                'mimes:xlsx,xls,csv',
                'max:10240', // 10MB in kilobytes
            ],
            'chunk_size' => ['nullable', 'integer', 'min:100', 'max:5000'],
            'override' => ['nullable', Rule::in(['true', 'false', '1', '0', 1, 0])],
        ];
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

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        // Set default chunk size if not provided
        if (! $this->has('chunk_size')) {
            $this->merge(['chunk_size' => 1000]);
        }
    }

    /**
     * Get the chunk size.
     */
    public function getChunkSize(): int
    {
        return (int) $this->input('chunk_size', 1000);
    }

    public function getOverride(): bool
    {
        return filter_var($this->input('override', true), FILTER_VALIDATE_BOOLEAN);
    }
}
