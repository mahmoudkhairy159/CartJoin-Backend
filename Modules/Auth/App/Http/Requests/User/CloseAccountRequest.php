<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\User;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class CloseAccountRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['current_password' => ['required', 'string', 'max:128']];
    }
}
