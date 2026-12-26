<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests\Admin\Reporting;

use Illuminate\Contracts\Validation\Validator;
use Modules\Wallet\App\Http\Requests\WalletFindingsRequest;

final class ShowWalletRunRequest extends WalletFindingsRequest
{
    use ScopesWalletQueries;

    public function rules(): array
    {
        return $this->scopeRules() + ['findings_page' => ['sometimes', 'integer', 'min:1']];
    }

    protected function failedValidation(Validator $validator): void
    {
        if (! $validator->errors()->has('tenant_id')) {
            $tenant = $validator->getData()['tenant_id'] ?? null;
            $this->assertVisible($tenant === null ? null : (int) $tenant);
        }

        parent::failedValidation($validator);
    }
}
