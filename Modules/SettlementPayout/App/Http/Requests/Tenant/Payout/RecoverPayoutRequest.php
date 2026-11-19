<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Tenant\Payout;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class RecoverPayoutRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'vendor_payout_account_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:2000'],
            'transfer_confirmed_absent' => ['required', 'accepted'],
            'idempotency_key' => ['required', 'string', 'max:191'],
        ];
    }
}
