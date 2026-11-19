<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class BillingNoticeVerifyRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'tenant_id' => ['prohibited'],
            'email' => ['prohibited'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/D'],
        ];
    }
}
