<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests\Tenant\Adjustment;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\Wallet\App\Enums\WalletAdjustmentDirection;
use Modules\Wallet\App\Enums\WalletAdjustmentStatus;

final class ListWalletAdjustmentsRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'status' => ['nullable', 'integer', Rule::enum(WalletAdjustmentStatus::class)],
            'direction' => ['nullable', 'integer', Rule::enum(WalletAdjustmentDirection::class)],
        ];
    }
}
