<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests\Admin\Reporting;

use Modules\Wallet\App\Http\Requests\WalletCasesRequest;

final class ListWalletCasesRequest extends WalletCasesRequest
{
    use ScopesWalletQueries;

    public function rules(): array
    {
        return parent::rules() + $this->scopeRules();
    }
}
