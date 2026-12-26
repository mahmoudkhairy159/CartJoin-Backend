<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\Wallet\App\Enums\WalletAccountStatus;

abstract class WalletAccountsRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return parent::rules() + $this->idRules('currency_id') + [
            'status' => ['nullable', 'integer', Rule::enum(WalletAccountStatus::class)],
        ];
    }
}
