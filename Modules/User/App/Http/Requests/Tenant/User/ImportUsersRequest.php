<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\Tenant\User;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class ImportUsersRequest extends BaseFormRequest
{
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
                'max:10240', // 10MB max
            ],
            'chunk_size' => [
                'nullable',
                'integer',
                'min:10',
                'max:1000',
            ],
            'override' => [
                'nullable',
                Rule::in(['true', 'false', '1', '0', 1, 0]),
            ],
        ];
    }

    /**
     * Get custom validation attributes.
     */
    public function attributes(): array
    {
        return [
            'file' => __('user::app.import.file'),
            'chunk_size' => __('user::app.import.chunk_size'),
        ];
    }

    /**
     * Get the chunk size from request or default.
     */
    public function getChunkSize(): int
    {
        return (int) $this->input('chunk_size', 500);
    }

    public function getOverride(): bool
    {
        return filter_var($this->input('override', true), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Get validated file.
     */
    public function getFile(): UploadedFile
    {
        return $this->file('file');
    }
}
