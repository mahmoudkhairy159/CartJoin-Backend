<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\User;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ProveCustomerMergeRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'case_id' => ['required', 'integer', 'min:1'],
            'surviving_customer_id' => ['required', 'integer', 'min:1'],
            'current_password' => ['required', 'string', 'max:128'],
        ];
    }
}
