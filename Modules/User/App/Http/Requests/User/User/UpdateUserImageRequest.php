<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\User\User;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateUserImageRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $rules = [
            'image' => ['required', 'image', 'mimes:jpeg,png,jpg,bmp,svg,webp', 'max:15360'],
        ];

        return $rules;
    }
}
