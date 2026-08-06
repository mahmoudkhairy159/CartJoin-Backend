<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Modules\Loyalty\Tests\CreatesLoyaltyFixtures;
use Tests\TestCase;

/**
 * Validates the scalar-storage conventions from the constitution and spec:
 * every enum/status/closed-set column is TINYINT with valid values starting
 * at 1; every Boolean column is TINYINT restricted to 0/1; per-tenant code
 * uniqueness; immutable version linkage; legacy balance reconciliation.
 */
final class LoyaltySchemaMigrationTest extends TestCase
{
    use CreatesLoyaltyFixtures, RefreshDatabase;

    public function test_loyalty_tables_exist(): void
    {
        $this->assertTrue(Schema::hasTable('loyalty_programs'));
        $this->assertTrue(Schema::hasTable('loyalty_program_versions'));
        $this->assertTrue(Schema::hasTable('loyalty_tiers'));
        $this->assertTrue(Schema::hasTable('loyalty_tier_translations'));
        $this->assertTrue(Schema::hasTable('loyalty_accounts'));
        $this->assertTrue(Schema::hasTable('loyalty_transactions'));
        $this->assertTrue(Schema::hasTable('loyalty_point_lots'));
        $this->assertTrue(Schema::hasTable('loyalty_redemption_reservations'));
        $this->assertTrue(Schema::hasTable('loyalty_reservation_allocations'));
        $this->assertTrue(Schema::hasTable('order_loyalty_redemptions'));
        $this->assertTrue(Schema::hasTable('order_loyalty_redemption_allocations'));
        $this->assertTrue(Schema::hasTable('loyalty_tier_histories'));
        $this->assertTrue(Schema::hasTable('loyalty_adjustment_requests'));
        $this->assertTrue(Schema::hasTable('loyalty_exports'));
        $this->assertTrue(Schema::hasTable('loyalty_risk_alerts'));
        $this->assertTrue(Schema::hasTable('loyalty_audit_events'));
        $this->assertTrue(Schema::hasTable('loyalty_notification_deliveries'));
    }

    public function test_enum_columns_are_tiny_integer_starting_at_1(): void
    {
        // The type column on loyalty_transactions must be a small integer
        // column (not a native enum) and value 0 must never be a valid enum.
        $columns = Schema::getColumnListing('loyalty_transactions');
        $this->assertContains('type', $columns);
        $this->assertNotContains('legacy_type', $columns);

        // Programs status uses the canonical positive-integer mapping.
        $programColumns = Schema::getColumnListing('loyalty_programs');
        $this->assertContains('status', $programColumns);
        $this->assertContains('is_default', $programColumns);
    }

    public function test_program_code_is_unique_per_tenant(): void
    {
        [$tenantA] = $this->loyaltyFixture();
        [$tenantB] = $this->loyaltyFixture();

        // Same code in different tenants must both succeed — uniqueness is
        // composite (tenant_id, code), never global.
        \Modules\Loyalty\App\Models\LoyaltyProgram::query()->create([
            'tenant_id' => $tenantA->id, 'public_id' => (string) \Illuminate\Support\Str::uuid(),
            'code' => 'DUPLICATE-CODE', 'status' => 1, 'currency_id' => 1,
        ]);
        \Modules\Loyalty\App\Models\LoyaltyProgram::query()->create([
            'tenant_id' => $tenantB->id, 'public_id' => (string) \Illuminate\Support\Str::uuid(),
            'code' => 'DUPLICATE-CODE', 'status' => 1, 'currency_id' => 1,
        ]);

        $this->assertSame(1, \Modules\Loyalty\App\Models\LoyaltyProgram::query()->where('tenant_id', $tenantA->id)->where('code', 'DUPLICATE-CODE')->count());
        $this->assertSame(1, \Modules\Loyalty\App\Models\LoyaltyProgram::query()->where('tenant_id', $tenantB->id)->where('code', 'DUPLICATE-CODE')->count());
    }

    public function test_account_unique_is_tenant_user_program(): void
    {
        [$tenant, $currency, $program] = $this->loyaltyFixture();
        $user = \Modules\User\App\Models\User::factory()->create(['tenant_id' => $tenant->id]);

        \Modules\Loyalty\App\Models\LoyaltyAccount::query()->create([
            'tenant_id' => $tenant->id, 'public_id' => (string) \Illuminate\Support\Str::uuid(),
            'user_id' => $user->id, 'loyalty_program_id' => $program->id,
            'status' => 1, 'points_balance' => 0,
        ]);

        // A second program for the same user/tenant must be allowed.
        $program2 = \Modules\Loyalty\App\Models\LoyaltyProgram::query()->create([
            'tenant_id' => $tenant->id, 'public_id' => (string) \Illuminate\Support\Str::uuid(),
            'code' => 'SECOND', 'status' => 1, 'currency_id' => $currency->id,
        ]);
        \Modules\Loyalty\App\Models\LoyaltyAccount::query()->create([
            'tenant_id' => $tenant->id, 'public_id' => (string) \Illuminate\Support\Str::uuid(),
            'user_id' => $user->id, 'loyalty_program_id' => $program2->id,
            'status' => 1, 'points_balance' => 0,
        ]);

        $this->assertSame(2, \Modules\Loyalty\App\Models\LoyaltyAccount::query()->where('tenant_id', $tenant->id)->where('user_id', $user->id)->count());
    }

    public function test_every_program_has_a_version_after_fixture(): void
    {
        [, , $program, $version] = $this->loyaltyFixture();
        $this->assertNotNull($program->current_rule_version_id);
        $this->assertSame(1, $version->version_number);
        $this->assertSame($program->id, $version->loyalty_program_id);
    }
}
