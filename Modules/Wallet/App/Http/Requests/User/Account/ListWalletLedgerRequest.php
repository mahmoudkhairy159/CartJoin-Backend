<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests\User\Account;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Validation\Validator;
use Modules\Wallet\App\Contracts\WalletAccountServiceInterface;
use Modules\Wallet\App\Http\Requests\WalletLedgerRequest;

final class ListWalletLedgerRequest extends WalletLedgerRequest
{
    protected function failedValidation(Validator $validator): void
    {
        app(WalletAccountServiceInterface::class)->assertLedgerVisible(
            app(TenantContextInterface::class)->id() ?? abort(404),
            (string) $this->route('publicId'),
            (int) $this->user('user-api')->getAuthIdentifier(),
        );

        parent::failedValidation($validator);
    }
}
