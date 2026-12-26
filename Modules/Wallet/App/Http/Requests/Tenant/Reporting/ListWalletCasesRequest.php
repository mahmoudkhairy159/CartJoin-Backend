<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests\Tenant\Reporting;

use Modules\Wallet\App\Http\Requests\WalletCasesRequest;

final class ListWalletCasesRequest extends WalletCasesRequest
{
    public function authorize(): bool
    {
        return $this->user('tenant-api') !== null;
    }
}
