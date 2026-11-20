<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Tenant\Payout;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class VerifyPayoutEvidenceRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $bankIdentifier = ['string', 'max:128', 'regex:/\A[A-Za-z0-9][A-Za-z0-9._:\/-]*\z/D'];

        return [
            'outcome' => ['required', 'in:paid,not_executed'],
            'evidence_reference' => ['required', 'string', 'max:255', 'regex:/\A[^\x00-\x1F\x7F]+\z/u'],
            'bank_account_reference' => ['required', ...$bankIdentifier],
            'bank_transaction_id' => ['required_if:outcome,paid', 'prohibited_unless:outcome,paid', ...$bankIdentifier],
            'amount' => ['required_if:outcome,paid', 'prohibited_unless:outcome,paid', 'regex:/\A\d{1,10}(\.\d{1,2})?\z/D'],
            'currency_id' => ['required_if:outcome,paid', 'prohibited_unless:outcome,paid', 'integer', 'min:1'],
            'destination_reference' => ['required_if:outcome,paid', 'prohibited_unless:outcome,paid', 'string', 'max:255'],
            'transferred_at' => ['required_if:outcome,paid', 'prohibited_unless:outcome,paid', 'date',
                'regex:/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})\z/D'],
        ];
    }
}
