<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\Http\Requests\Admin\ServiceCenter;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class ImportServiceCentersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'mimes:xlsx,xls,csv',
                'max:10240',
            ],
            'chunk_size' => [
                'nullable',
                'integer',
                'min:10',
                'max:1000',
            ],
            'override' => ['nullable', Rule::in(['true', 'false', '1', '0', 1, 0])],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => __('maintenance::app.validation.validation_error'),
            'statusCode' => 422,
        ], 422));
    }

    public function attributes(): array
    {
        return [
            'file' => __('maintenance::app.import.file'),
            'chunk_size' => __('maintenance::app.import.chunk_size'),
        ];
    }

    public function getChunkSize(): int
    {
        return (int) $this->input('chunk_size', 500);
    }

    public function getOverride(): bool
    {
        return filter_var($this->input('override', true), FILTER_VALIDATE_BOOLEAN);
    }

    public function getFile(): \Illuminate\Http\UploadedFile
    {
        return $this->file('file');
    }
}
