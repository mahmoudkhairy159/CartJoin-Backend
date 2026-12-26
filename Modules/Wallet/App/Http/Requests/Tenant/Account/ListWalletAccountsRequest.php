<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests\Tenant\Account;

use Modules\Wallet\App\Http\Requests\WalletAccountsRequest;

final class ListWalletAccountsRequest extends WalletAccountsRequest
{
    public function authorize(): bool
    {
        return $this->user('tenant-api') !== null;
    }
}
