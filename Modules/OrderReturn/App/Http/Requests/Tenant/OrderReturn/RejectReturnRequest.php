<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Requests\Tenant\OrderReturn;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

/**
 * The reason is required, not optional: a rejection is the one outcome the
 * customer is entitled to an explanation for, and it is persisted to
 * `rejection_reason` separately from the customer's own `reason`.
 */
class RejectReturnRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }
}
