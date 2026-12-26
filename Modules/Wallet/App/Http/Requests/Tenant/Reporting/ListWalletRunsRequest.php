<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests\Tenant\Reporting;

use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class ListWalletRunsRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return ['page' => ['sometimes', 'integer', 'min:1']];
    }
}
