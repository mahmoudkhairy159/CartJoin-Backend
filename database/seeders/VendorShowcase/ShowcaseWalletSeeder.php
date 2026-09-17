<?php

declare(strict_types=1);

namespace Database\Seeders\VendorShowcase;

use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;
use Modules\Wallet\App\Enums\WalletAccountStatus;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Models\WalletLedgerEntry;

/**
 * `WalletDatabaseSeeder` is a deliberate no-op ("monetary balances are
 * NEVER seeded — accounts are created lazily on first credit"). This
 * seeder intentionally overrides that for the showcase customer only, so
 * the "everything has real, cross-referenced data" scenario also covers
 * the wallet module: one account with a small positive balance and one
 * goodwill-credit ledger entry (a realistic reason a marketplace would
 * proactively credit a customer's wallet — e.g. a service-recovery
 * gesture — that isn't tied to any specific order).
 *
 * Holds are deliberately skipped: an active hold with no corresponding
 * order/checkout in flight would be an inconsistent, fabricated row, and
 * none of the showcase orders are mid-checkout against this wallet.
 */
class ShowcaseWalletSeeder extends Seeder
{
    use ReportsSeederStatistics;

    private const CREDIT_AMOUNT = '50.00';

    public function run(): void
    {
        $tenant = Tenant::query()->where('code', ShowcaseCatalogSeeder::TENANT_CODE)->first();

        if (! $tenant) {
            $this->command?->warn('ShowcaseWalletSeeder: anchor tenant not found.');

            return;
        }

        $customerId = Order::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('order_number', 'like', 'SHOWCASE-%')
            ->orderBy('id')
            ->value('user_id');

        $currencyId = TenantSetting::withoutGlobalScopes()->where('tenant_id', $tenant->id)->value('currency_id');

        if ($customerId === null || $currencyId === null) {
            $this->command?->warn('ShowcaseWalletSeeder: run ShowcaseOrderSeeder/TenantSetting seeders first.');

            return;
        }

        $accountKey = ['tenant_id' => $tenant->id, 'user_id' => $customerId, 'currency_id' => $currencyId];
        $existingAccount = WalletAccount::withoutGlobalScopes()->where($accountKey)->first();

        $account = WalletAccount::withoutGlobalScopes()->updateOrCreate(
            $accountKey,
            [
                'public_id' => $existingAccount?->public_id ?? (string) Str::uuid(),
                'balance' => $existingAccount?->balance ?? '0.00',
                'held_balance' => $existingAccount?->held_balance ?? '0.00',
                'status' => WalletAccountStatus::ACTIVE->value,
                'lock_version' => $existingAccount?->lock_version ?? 0,
                'last_activity_at' => now(),
            ]
        );

        $idempotencyKey = "showcase-wallet-goodwill-{$tenant->id}-{$customerId}";
        $entry = WalletLedgerEntry::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($entry === null) {
            $before = (string) $account->balance;
            $after = bcadd($before, self::CREDIT_AMOUNT, 2);
            $sourceEventKey = "showcase-wallet-goodwill-event-{$tenant->id}-{$customerId}";
            $payloadHash = hash('sha256', json_encode([
                'tenant_id' => $tenant->id,
                'wallet_account_id' => $account->id,
                'entry_type' => WalletLedgerEntryType::GOODWILL_CREDIT->value,
                'amount' => self::CREDIT_AMOUNT,
                'idempotency_key' => $idempotencyKey,
            ]));

            $entry = WalletLedgerEntry::withoutGlobalScopes()->create([
                'public_id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'wallet_account_id' => $account->id,
                'currency_id' => $currencyId,
                'entry_type' => WalletLedgerEntryType::GOODWILL_CREDIT->value,
                'amount' => self::CREDIT_AMOUNT,
                'balance_before' => $before,
                'balance_after' => $after,
                'idempotency_key' => $idempotencyKey,
                'source_event_key' => $sourceEventKey,
                'payload_hash' => $payloadHash,
                'reason_code' => 'goodwill_service_recovery',
                'description' => 'Vendor showcase goodwill credit — service-recovery gesture for the marketplace customer.',
                'effective_at' => now(),
            ]);

            $account->forceFill(['balance' => $after, 'last_activity_at' => now()])->save();
        }

        $this->seedStatistics('ShowcaseWalletSeeder', [
            'Tenant' => $tenant->code,
            'Customer user_id' => $customerId,
            'Wallet account id' => $account->id,
            'Wallet balance' => $account->balance,
            'Ledger entry id' => $entry->id,
            'Holds seeded' => 0,
        ]);
    }
}
