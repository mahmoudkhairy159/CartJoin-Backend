<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Admin\Vendor;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class ImportVendorsRequest extends BaseFormRequest
{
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

    public function attributes(): array
    {
        return [
            'file' => __('vendor::app.import.file'),
            'chunk_size' => __('vendor::app.import.chunk_size'),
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

    public function getFile(): UploadedFile
    {
        return $this->file('file');
    }
}
