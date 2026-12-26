<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Requests\Admin\Commission;

use Illuminate\Validation\Rule;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Http\Requests\LedgerListRequest;

final class ListCommissionDropdownRequest extends LedgerListRequest
{
    protected const GUARD = 'admin-api';

    public function rules(): array
    {
        return [
            ...$this->commonRules(),
            'status' => ['sometimes', 'integer', Rule::enum(CommissionStatus::class)],
        ];
    }
}
