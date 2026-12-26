<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests\Admin\Reporting;

use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

class WalletOverviewRequest extends ListQueryRequest
{
    use ScopesWalletQueries;

    public function rules(): array
    {
        return $this->scopeRules() + $this->idRules('currency_id');
    }
}
