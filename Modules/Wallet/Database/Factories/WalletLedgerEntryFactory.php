<?php

declare(strict_types=1);

namespace Modules\Wallet\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;
use Modules\Wallet\App\Models\WalletLedgerEntry;

class WalletLedgerEntryFactory extends Factory
{
    protected $model = WalletLedgerEntry::class;

    public function definition(): array
    {
        return [
            'public_id' => (string) Str::uuid(),
            'tenant_id' => 1,
            'wallet_account_id' => 1,
            'currency_id' => 1,
            'entry_type' => WalletLedgerEntryType::GOODWILL_CREDIT->value,
            'amount' => '10.00',
            'balance_before' => '0.00',
            'balance_after' => '10.00',
            'idempotency_key' => 'test-'.Str::uuid()->toString(),
            'source_event_key' => 'test-'.Str::uuid()->toString(),
            'payload_hash' => hash('sha256', Str::random()),
            'effective_at' => now(),
            'created_at' => now(),
        ];
    }
}
