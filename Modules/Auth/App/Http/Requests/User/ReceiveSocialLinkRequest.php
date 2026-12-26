<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\User;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ReceiveSocialLinkRequest extends BaseFormRequest
{
    public function validationData(): array
    {
        return $this->query->all();
    }

    public function rules(): array
    {
        return [
            'state' => ['required', 'string'],
            // The provider code is opaque. Preserve the 2048-byte transport limit.
            'code' => ['bail', 'required', 'string', 'regex:/\A.{1,2048}\z/s'],
        ];
    }
}
