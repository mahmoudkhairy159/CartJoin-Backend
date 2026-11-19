<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Requests\Tenant\OrderReturn;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\OrderReturn\App\Enums\ReturnRefundMethod;

/**
 * `method` only — never an amount (REQ-053-005).
 *
 * `amount` is `prohibited` rather than simply unlisted: a client that sends
 * a figure has to be told it was refused. Silently ignoring it would let an
 * integrator believe they had capped or set the refund, when in fact the
 * number always comes from Refund's own refundable-balance computation.
 */
class RefundReturnRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'method' => ['required', 'integer', Rule::in([
                ReturnRefundMethod::ORIGINAL_PAYMENT->value,
                ReturnRefundMethod::STORE_CREDIT->value,
            ])],
            'amount' => ['prohibited'],
        ];
    }
}
