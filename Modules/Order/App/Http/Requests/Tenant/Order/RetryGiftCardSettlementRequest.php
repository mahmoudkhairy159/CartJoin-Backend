<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Requests\Tenant\Order;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class RetryGiftCardSettlementRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'expected_attempts' => ['required', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
