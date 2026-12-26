<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Requests;

use Illuminate\Validation\Rule;
use Modules\Commission\App\Enums\CommissionAdjustmentType;

abstract class AdjustmentListRequest extends LedgerListRequest
{
    public function rules(): array
    {
        $id = ['sometimes', 'integer', 'min:1'];

        return [
            ...$this->commonRules(),
            ...$this->rangeRules(),
            'refundId' => $id,
            'actorId' => $id,
            'actorType' => ['sometimes', 'string', 'max:255'],
            'orderItemCommissionId' => $id,
            'type' => ['sometimes', 'integer', Rule::enum(CommissionAdjustmentType::class)],
        ];
    }
}
