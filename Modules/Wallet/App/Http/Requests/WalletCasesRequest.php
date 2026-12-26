<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\Wallet\App\Enums\WalletReconciliationCaseType;
use Modules\Wallet\App\Enums\WalletReconciliationSeverity;
use Modules\Wallet\App\Enums\WalletReconciliationStatus;

abstract class WalletCasesRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'status' => ['nullable', 'integer', Rule::enum(WalletReconciliationStatus::class)],
            'severity' => ['nullable', 'integer', Rule::enum(WalletReconciliationSeverity::class)],
            'case_type' => ['nullable', 'integer', Rule::enum(WalletReconciliationCaseType::class)],
        ];
    }
}
