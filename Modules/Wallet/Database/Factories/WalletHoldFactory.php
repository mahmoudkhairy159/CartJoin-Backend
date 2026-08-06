<?php

declare(strict_types=1);

namespace Modules\Wallet\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Wallet\App\Enums\WalletHoldStatus;
use Modules\Wallet\App\Models\WalletHold;

class WalletHoldFactory extends Factory
{
    protected $model = WalletHold::class;

    public function definition(): array
    {
        return [
            'public_id' => (string) Str::uuid(),
            'tenant_id' => 1,
            'wallet_account_id' => 1,
            'currency_id' => 1,
            'amount' => '10.00',
            'status' => WalletHoldStatus::ACTIVE->value,
            'idempotency_key' => 'test-'.Str::uuid()->toString(),
            'source_event_key' => 'test-'.Str::uuid()->toString(),
            'payload_hash' => hash('sha256', Str::random()),
            'expires_at' => now()->addMinutes(30),
        ];
    }
}
