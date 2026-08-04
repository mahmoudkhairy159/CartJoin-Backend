<?php

declare(strict_types=1);

namespace Modules\Refund\App\Http\Requests\Tenant\Refund;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class SettleRefundRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'comment' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
