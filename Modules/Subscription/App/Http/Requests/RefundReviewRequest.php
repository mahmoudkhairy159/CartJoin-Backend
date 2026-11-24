<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class RefundReviewRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['capture_reference' => ['required', 'string', 'regex:/^\d{1,25}$/D'],
            'refund_reference' => ['required', 'string', 'regex:/^\d{1,25}$/D', 'different:capture_reference'],
            'amount' => ['required', 'decimal:0,2', 'gt:0', 'max:99999999.99'], 'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'tenant_id' => ['prohibited']];
    }
}
