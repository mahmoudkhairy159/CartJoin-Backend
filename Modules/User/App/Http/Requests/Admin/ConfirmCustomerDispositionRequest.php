<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\Admin;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ConfirmCustomerDispositionRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['confirm' => ['required', 'accepted']];
    }
}
