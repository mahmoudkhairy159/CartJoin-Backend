<?php

declare(strict_types=1);

namespace Modules\Refund\App\Http\Requests\Tenant\Refund;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class VerifyRefundRequest extends BaseFormRequest
{
    /**
     * The verify action takes no body: the refund is resolved from the
     * route and the tenant from the authenticated guard, and the gateway
     * inquiry owns the outcome.
     */
    public function rules(): array
    {
        return [];
    }
}
