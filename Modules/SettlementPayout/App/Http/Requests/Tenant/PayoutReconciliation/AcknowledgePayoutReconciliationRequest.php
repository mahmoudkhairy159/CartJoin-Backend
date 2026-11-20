<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Tenant\PayoutReconciliation;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class AcknowledgePayoutReconciliationRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'classification_version' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/D'],
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
        ];
    }
}
