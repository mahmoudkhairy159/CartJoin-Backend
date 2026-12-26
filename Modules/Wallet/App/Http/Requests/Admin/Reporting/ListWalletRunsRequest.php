<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests\Admin\Reporting;

use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class ListWalletRunsRequest extends ListQueryRequest
{
    use ScopesWalletQueries;

    public function rules(): array
    {
        return $this->scopeRules() + ['page' => ['sometimes', 'integer', 'min:1']];
    }
}
