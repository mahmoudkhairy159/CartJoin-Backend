<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests\Tenant\Reporting;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Validation\Validator;
use Modules\Wallet\App\Http\Requests\WalletFindingsRequest;

final class ShowWalletRunRequest extends WalletFindingsRequest
{
    public function rules(): array
    {
        return ['findings_page' => ['sometimes', 'integer', 'min:1']];
    }

    protected function failedValidation(Validator $validator): void
    {
        $this->assertVisible(app(TenantContextInterface::class)->id() ?? abort(404));

        parent::failedValidation($validator);
    }
}
