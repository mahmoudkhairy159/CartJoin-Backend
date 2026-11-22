<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\User;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class RequestCustomerDataExport extends BaseFormRequest
{
    public function rules(): array
    {
        return ['current_password' => ['required', 'string', 'max:128']];
    }
}
