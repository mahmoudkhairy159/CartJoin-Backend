<?php

declare(strict_types=1);

namespace Modules\Wallet\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Wallet\App\Enums\WalletAccountStatus;
use Modules\Wallet\App\Models\WalletAccount;

/**
 * WalletAccount factory (T044).
 */
class WalletAccountFactory extends Factory
{
    protected $model = WalletAccount::class;

    public function definition(): array
    {
        return [
            'public_id' => (string) Str::uuid(),
            'tenant_id' => 1,
            'user_id' => 1,
            'currency_id' => 1,
            'balance' => '0.00',
            'held_balance' => '0.00',
            'status' => WalletAccountStatus::ACTIVE->value,
            'lock_version' => 0,
            'last_activity_at' => now(),
        ];
    }
}
