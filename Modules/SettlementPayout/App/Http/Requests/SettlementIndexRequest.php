<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests;

use App\Support\ListDateRange;
use Illuminate\Validation\Rule;
use Modules\SettlementPayout\App\Enums\SettlementStatus;

abstract class SettlementIndexRequest extends FinanceIndexRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...$this->referenceRules(),
            'status' => ['nullable', 'integer', Rule::enum(SettlementStatus::class)],
            'settlementNumber' => ['nullable', 'string', 'max:255'],
            'periodFrom' => ['nullable', 'string', 'date_format:Y-m-d'],
            'periodTo' => ['nullable', 'string', 'date_format:Y-m-d'],
            ...ListDateRange::rules(),
        ];
    }
}
