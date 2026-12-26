<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests;

use App\Support\ListDateRange;
use Illuminate\Validation\Rule;
use Modules\SettlementPayout\App\Enums\PayoutStatus;

abstract class PayoutIndexRequest extends FinanceIndexRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...$this->referenceRules(),
            'status' => ['nullable', 'integer', Rule::enum(PayoutStatus::class)],
            'settlementId' => ['nullable', 'integer', 'min:1'],
            'payoutNumber' => ['nullable', 'string', 'max:255'],
            'transferReference' => ['nullable', 'string', 'max:255'],
            ...$this->amountRules(),
            ...ListDateRange::rules(),
            ...$this->reconciliationRules(),
        ];
    }

    protected function reconciliationRules(): array
    {
        return [
            'staleProcessing' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'paidMissingEvidence' => ['nullable', 'boolean'],
        ];
    }
}
