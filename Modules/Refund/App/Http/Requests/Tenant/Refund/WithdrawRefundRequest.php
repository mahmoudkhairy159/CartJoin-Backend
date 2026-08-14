<?php

declare(strict_types=1);

namespace Modules\Refund\App\Http\Requests\Tenant\Refund;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class WithdrawRefundRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }
}
