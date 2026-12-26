<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests;

use Illuminate\Validation\Rule;
use Modules\SettlementPayout\App\Enums\SettlementLineType;

abstract class SettlementLineIndexRequest extends FinanceIndexRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'lineType' => ['nullable', 'integer', Rule::enum(SettlementLineType::class)],
        ];
    }
}
