<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Tenant\PayoutReconciliation;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\SettlementPayout\App\Enums\PayoutReconciliationEntryType;
use Modules\SettlementPayout\App\Enums\PayoutReconciliationStatus;

final class ListPayoutReconciliationEntriesRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'integer', Rule::in(PayoutReconciliationStatus::getValues())],
            'entry_type' => ['sometimes', 'integer', Rule::in(PayoutReconciliationEntryType::getValues())],
            'include_acknowledged' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
