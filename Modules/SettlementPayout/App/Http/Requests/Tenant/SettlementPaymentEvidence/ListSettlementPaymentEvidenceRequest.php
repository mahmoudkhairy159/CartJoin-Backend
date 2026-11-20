<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Tenant\SettlementPaymentEvidence;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\SettlementPayout\App\Enums\SettlementPaymentEvidenceKind as Kind;

final class ListSettlementPaymentEvidenceRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'tenant_id' => ['prohibited'], 'kind' => ['sometimes', 'integer', Rule::in(Kind::getValues())],
            'order_id' => ['sometimes', 'integer', 'min:1'], 'pending' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'], 'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
