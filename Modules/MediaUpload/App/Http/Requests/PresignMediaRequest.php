<?php

declare(strict_types=1);

namespace Modules\MediaUpload\App\Http\Requests;

class PresignMediaRequest extends MediaRequest
{
    public function rules(): array
    {
        return [
            'file_name' => ['required', 'string', 'max:255'],
            'file_type' => ['required', 'string', 'max:191'],
            'file_size' => ['required', 'integer', 'min:1'],
            'upload_group_uuid' => ['required', 'uuid'],
            'model' => ['required', 'string', 'max:100'],
        ];
    }
}
