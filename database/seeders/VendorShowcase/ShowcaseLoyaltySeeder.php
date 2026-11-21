<?php

declare(strict_types=1);

namespace Database\Seeders\VendorShowcase;

use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Loyalty\App\Enums\LoyaltyAccountStatus;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;
use Modules\Loyalty\App\Models\LoyaltyAccount;
use Modules\Loyalty\App\Models\LoyaltyProgram;
use Modules\Loyalty\App\Models\LoyaltyTransaction;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;

/**
 * Enrolls the showcase customer in tenant TEN001's existing loyalty program
 * ("EG-REWARDS", seeded by `LoyaltySeeder`) and earns points from the
 * showcase `delivered` order — the one order in the lifecycle that's both
 * paid and fulfilled, matching `LoyaltyTransactionType::PURCHASE_EARN`'s
 * real trigger point.
 *
 * Earn-rate: the program row exposes an explicit
 * `points_per_currency_unit` column (`LoyaltySeeder` sets it to `1.0000`
 * for every tenant, i.e. "1 point per 1 EGP spent" per that seeder's own
 * docblock), so points are computed as
 * `floor(order.grand_total * points_per_currency_unit)` — no additional
 * assumption needed since the program config is explicit here.
 *
 * No tenant-6 loyalty tiers exist yet (`loyalty_tiers` is empty for this
 * tenant), so `tier_id` is left null — consistent with a brand-new account
 * that hasn't qualified into a tier.
 */
class ShowcaseLoyaltySeeder extends Seeder
{
    use ReportsSeederStatistics;

    private const PROGRAM_CODE = 'EG-REWARDS';

    public function run(): void
    {
        $tenant = Tenant::query()->where('code', ShowcaseCatalogSeeder::TENANT_CODE)->first();

        if (! $tenant) {
            $this->command?->warn('ShowcaseLoyaltySeeder: anchor tenant not found.');

            return;
        }

        $program = LoyaltyProgram::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('code', self::PROGRAM_CODE)
            ->first();

        $deliveredOrder = Order::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('order_number', 'like', 'SHOWCASE-%')
            ->where('status', OrderStatusCode::DELIVERED->value)
            ->orderBy('id')
            ->first();

        if ($program === null || $deliveredOrder === null || $deliveredOrder->user_id === null) {
            $this->command?->warn('ShowcaseLoyaltySeeder: run LoyaltySeeder/ShowcaseOrderSeeder first.');

            return;
        }

        $earnRate = (string) ($program->points_per_currency_unit ?? '1.0000');
        // Points are always whole units; bcmul's 0-scale result truncates
        // (floors) any fractional remainder, matching a real earn engine.
        $points = (int) bcmul((string) $deliveredOrder->grand_total, $earnRate, 0);
        $qualifyingSpendMinor = (int) bcmul((string) $deliveredOrder->grand_total, '100', 0);
        $activityAt = $deliveredOrder->paid_at ?? $deliveredOrder->placed_at ?? now();

        $accountKey = [
            'tenant_id' => $tenant->id,
            'user_id' => $deliveredOrder->user_id,
            'loyalty_program_id' => $program->id,
        ];
        $existingAccount = LoyaltyAccount::withoutGlobalScopes()->where($accountKey)->first();

        $account = LoyaltyAccount::withoutGlobalScopes()->updateOrCreate(
            $accountKey,
            [
                'public_id' => $existingAccount?->public_id ?? (string) Str::uuid(),
                'status' => LoyaltyAccountStatus::ACTIVE->value,
                'tier_id' => null,
                'tier_qualified_at' => null,
                'tier_expires_at' => null,
                'last_activity_at' => $activityAt,
                'points_balance' => $points,
                'reserved_points' => 0,
                'lifetime_points_earned' => $points,
                'qualifying_points' => $points,
                'qualifying_spend_minor' => $qualifyingSpendMinor,
            ]
        );

        $idempotencyKey = "showcase-loyalty-earn-{$tenant->id}-{$deliveredOrder->id}";
        $transaction = LoyaltyTransaction::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($transaction === null) {
            $transaction = LoyaltyTransaction::withoutGlobalScopes()->create([
                'public_id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'loyalty_account_id' => $account->id,
                'program_version_id' => null,
                'type' => LoyaltyTransactionType::PURCHASE_EARN->value,
                'points' => $points,
                'balance_before' => 0,
                'balance_after' => $points,
                'idempotency_key' => $idempotencyKey,
                'source_event_key' => "showcase-loyalty-earn-event-{$tenant->id}-{$deliveredOrder->id}",
                'reference_type' => 'order',
                'reference_id' => $deliveredOrder->id,
                'effective_at' => $activityAt,
                'calculation_snapshot' => [
                    'grand_total' => (string) $deliveredOrder->grand_total,
                    'points_per_currency_unit' => $earnRate,
                ],
                'notes' => 'Points earned for the delivered showcase order.',
            ]);
        }

        $this->seedStatistics('ShowcaseLoyaltySeeder', [
            'Tenant' => $tenant->code,
            'Program' => $program->code,
            'Customer user_id' => $deliveredOrder->user_id,
            'Loyalty account id' => $account->id,
            'Points balance' => $account->points_balance,
            'Earn transaction id' => $transaction->id,
        ]);
    }
}
