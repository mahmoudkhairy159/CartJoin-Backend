<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Tenant\Payout;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class RecordPaidPayoutRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'provider' => ['required', 'string', 'max:64'],
            'transfer_reference' => ['required', 'string', 'max:191'],
            'transferred_at' => ['required', 'date'],
            'proof_reference' => ['nullable', 'string', 'max:191'],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
