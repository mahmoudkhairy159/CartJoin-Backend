<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests;

use Illuminate\Support\Str;
use Modules\Currency\App\Models\Currency;
use Modules\Loyalty\App\Enums\LoyaltyAccountStatus;
use Modules\Loyalty\App\Enums\LoyaltyLotStatus;
use Modules\Loyalty\App\Enums\LoyaltyProgramStatus;
use Modules\Loyalty\App\Enums\LoyaltyProgramVersionStatus;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;
use Modules\Loyalty\App\Models\LoyaltyAccount;
use Modules\Loyalty\App\Models\LoyaltyPointLot;
use Modules\Loyalty\App\Models\LoyaltyProgram;
use Modules\Loyalty\App\Models\LoyaltyProgramVersion;
use Modules\Loyalty\App\Models\LoyaltyTransaction;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

/**
 * Shared fixtures for Loyalty tests. Builds a tenant + currency + active
 * program + version 1 + (optionally) an enrolled account with a balance.
 */
trait CreatesLoyaltyFixtures
{
    protected function loyaltyFixture(int $accountBalance = 0, array $programOverrides = [], array $versionOverrides = []): array
    {
        $tenant = Tenant::factory()->create();
        $currency = Currency::query()->create([
            'code' => strtoupper(fake()->unique()->lexify('???')),
            'symbol' => '¤',
            'exchange_rate' => '1.000000',
            'is_active' => 1,
        ]);

        $program = LoyaltyProgram::query()->create($programOverrides + [
            'tenant_id' => $tenant->id,
            'public_id' => (string) Str::uuid(),
            'code' => 'DEFAULT',
            'status' => LoyaltyProgramStatus::ACTIVE->value,
            'is_default' => 1,
            'currency_id' => $currency->id,
            'timezone' => 'UTC',
            'points_per_currency_unit' => '1.0000',
            'currency_per_point_redemption' => '0.0100',
            'min_redemption_points' => 1,
            'max_redemption_percentage' => '100.00',
            'points_expiry_days' => 365,
        ]);

        $version = LoyaltyProgramVersion::query()->create($versionOverrides + [
            'public_id' => (string) Str::uuid(),
            'tenant_id' => $tenant->id,
            'loyalty_program_id' => $program->id,
            'version_number' => 1,
            'status' => LoyaltyProgramVersionStatus::ACTIVE->value,
            'effective_from' => now(),
            'earn_numerator' => 1,
            'earn_denominator' => 1,
            'value_numerator' => 1,
            'value_denominator' => 100,
            'minimum_redemption_points' => 1,
            'redemption_increment' => 1,
            'percentage_cap' => '100.00',
            'reservation_ttl_minutes' => 30,
            'expiry_days' => 365,
            'qualification_metric' => 1,
            'qualification_window_days' => 365,
            'first_order_bonus_enabled' => 0,
            'first_order_bonus_points' => 0,
            'negative_floor' => 0,
            'adjustment_threshold_points' => 100,
            'maker_checker_required' => 1,
            'tenant_timezone' => 'UTC',
            'fund_discount' => 1,
            'fund_tax' => 0,
            'redeem_discount' => 1,
        ]);
        $program->update(['current_rule_version_id' => $version->id]);

        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $account = LoyaltyAccount::query()->create([
            'tenant_id' => $tenant->id,
            'public_id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'loyalty_program_id' => $program->id,
            'tier_id' => null,
            'status' => LoyaltyAccountStatus::ACTIVE->value,
            'points_balance' => $accountBalance,
            'reserved_points' => 0,
            'lifetime_points_earned' => $accountBalance,
            'qualifying_points' => $accountBalance,
            'qualifying_spend_minor' => 0,
            'lock_version' => 0,
            'last_activity_at' => now(),
        ]);

        if ($accountBalance > 0) {
            $transaction = LoyaltyTransaction::query()->create([
                'tenant_id' => $tenant->id,
                'public_id' => (string) Str::uuid(),
                'loyalty_account_id' => $account->id,
                'program_version_id' => $version->id,
                'type' => LoyaltyTransactionType::MIGRATION_CREDIT->value,
                'points' => $accountBalance,
                'balance_before' => 0,
                'balance_after' => $accountBalance,
                'idempotency_key' => 'fixture:opening:'.$account->id,
                'source_event_key' => 'fixture:opening:'.$account->id,
                'effective_at' => now(),
            ]);
            LoyaltyPointLot::query()->create([
                'tenant_id' => $tenant->id,
                'public_id' => (string) Str::uuid(),
                'loyalty_account_id' => $account->id,
                'source_transaction_id' => $transaction->id,
                'program_version_id' => $version->id,
                'original_points' => $accountBalance,
                'remaining_points' => $accountBalance,
                'reserved_points' => 0,
                'earned_at' => now(),
                'expires_at' => now()->addYear(),
                'status' => LoyaltyLotStatus::AVAILABLE->value,
                'lock_version' => 0,
            ]);
        }

        return [$tenant, $currency, $program, $version, $user, $account];
    }
}
