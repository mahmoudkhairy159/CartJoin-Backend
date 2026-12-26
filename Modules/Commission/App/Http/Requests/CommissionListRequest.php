<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Requests;

use Illuminate\Validation\Rule;
use Modules\Commission\App\Enums\CommissionResolutionSource;
use Modules\Commission\App\Enums\CommissionStatus;

abstract class CommissionListRequest extends LedgerListRequest
{
    public function rules(): array
    {
        return [
            ...$this->commonRules(),
            ...$this->rangeRules(),
            'status' => ['sometimes', 'integer', Rule::enum(CommissionStatus::class)],
            'resolutionSource' => ['sometimes', 'string', Rule::enum(CommissionResolutionSource::class)],
        ];
    }
}
