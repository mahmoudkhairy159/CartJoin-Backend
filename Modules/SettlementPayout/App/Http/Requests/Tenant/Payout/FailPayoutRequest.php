<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Tenant\Payout;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class FailPayoutRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'failure_code' => ['nullable', 'string', 'max:64'],
            'failure_reason' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
