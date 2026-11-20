<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Tenant\SettlementPaymentEvidence;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ReviewSettlementPaymentEvidenceRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['tenant_id' => ['prohibited'], 'approved' => ['required', 'boolean'], 'note' => ['required', 'string', 'min:10', 'max:1000']];
    }
}
