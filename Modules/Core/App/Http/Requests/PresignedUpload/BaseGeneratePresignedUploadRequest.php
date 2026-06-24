<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Requests\PresignedUpload;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Core\App\Constants\PresignedUploadConstants;
use Modules\Core\App\Services\PresignedUpload\ModelRegistry;

abstract class BaseGeneratePresignedUploadRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $supportedModels = ModelRegistry::getSupportedModels();
        $allowedMimeTypes = ModelRegistry::getAllowedMimeTypes($this->input('model'));

        return [
            'upload_group_uuid' => [
                'required',
                'string',
                'uuid',
            ],
            'model' => [
                'required',
                'string',
                Rule::in($supportedModels),
            ],
            'file_name' => [
                'required_without:files',
                'string',
                'max:'.PresignedUploadConstants::MAX_FILE_NAME_LENGTH,
            ],
            'file_type' => [
                'required_without:files',
                'string',
                Rule::in($allowedMimeTypes),
            ],
            'files' => [
                'required_without:file_name',
                'array',
                'min:1',
                'max:'.PresignedUploadConstants::MAX_BATCH_SIZE,
            ],
            'files.*.file_name' => [
                'required',
                'string',
                'max:'.PresignedUploadConstants::MAX_FILE_NAME_LENGTH,
            ],
            'files.*.file_type' => [
                'required',
                'string',
                Rule::in($allowedMimeTypes),
            ],
        ];
    }
}
