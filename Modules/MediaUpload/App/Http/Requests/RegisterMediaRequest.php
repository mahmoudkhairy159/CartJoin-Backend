<?php

declare(strict_types=1);

namespace Modules\MediaUpload\App\Http\Requests;

class RegisterMediaRequest extends MediaRequest
{
    public function rules(): array
    {
        return [
            's3_key' => ['required', 'string', 'max:1024'],
            'model' => ['required', 'string', 'max:100'],
        ];
    }
}
