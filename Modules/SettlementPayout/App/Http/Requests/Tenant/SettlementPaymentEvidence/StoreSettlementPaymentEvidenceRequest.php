<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Tenant\SettlementPaymentEvidence;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\SettlementPayout\App\Enums\SettlementPaymentEvidenceKind as Kind;

final class StoreSettlementPaymentEvidenceRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $reference = ['string', 'max:128', 'regex:/\A[A-Za-z0-9][A-Za-z0-9._:\/-]*\z/D'];
        $amount = ['string', 'regex:/\A\d{1,8}(\.\d{1,2})?\z/D'];

        return [
            'tenant_id' => ['prohibited'], 'vendor_id' => ['prohibited'], 'currency_id' => ['prohibited'],
            'kind' => ['required', 'integer', Rule::in(Kind::getValues())],
            'order_id' => ['required', 'integer', 'min:1'], 'payment_id' => ['required', 'integer', 'min:1'],
            'reference' => ['required', ...$reference],
            'case_reference' => ['required_if:kind,1,2,7', 'prohibited_unless:kind,1,2,7', ...$reference],
            'provider_transaction_reference' => ['required_if:kind,1,2,7', 'prohibited_unless:kind,1,2,7', ...$reference],
            'reverses_id' => ['required_if:kind,2,7', 'prohibited_unless:kind,2,7', 'integer', 'min:1'],
            'refund_id' => ['required_if:kind,5,6', 'prohibited_unless:kind,5,6', 'integer', 'min:1'],
            'evidence_sha256' => ['required', 'string', 'regex:/\A[A-Fa-f0-9]{64}\z/D'],
            'amount' => ['required', ...$amount],
            'movement_reference' => ['required_with:movement_amount', 'prohibited_unless:kind,1,2,7', ...$reference],
            'movement_amount' => ['required_with:movement_reference', 'prohibited_unless:kind,1,2,7', ...$amount],
            'seller_principal' => ['sometimes', 'prohibited_unless:kind,4', ...$amount],
            'effective_at' => ['required', 'string', 'date_format:Y-m-d\TH:i:sP,Y-m-d\TH:i:s\Z'],
        ];
    }
}
