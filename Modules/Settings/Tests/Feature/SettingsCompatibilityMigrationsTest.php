<?php

declare(strict_types=1);

namespace Modules\Settings\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Settings\App\Contracts\FeatureFlagServiceInterface;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

class SettingsCompatibilityMigrationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_guest_migrations_can_run_after_the_combined_migration(): void
    {
        DB::table(config('database.migrations.table'))->insert([
            'migration' => '2026_11_17_100000_add_guest_shopping',
            'batch' => 1,
        ]);
        $marker = require module_path('User', 'Database/migrations/2026_11_17_100000_add_guest_shopping_marker.php');
        $sessions = require module_path('Cart', 'Database/migrations/2026_11_17_100100_add_guest_shopping_sessions.php');

        $marker->up();
        $sessions->up();
        $sessions->down();
        $marker->down();

        $this->assertTrue(Schema::hasColumns('users', ['is_guest', 'guest_phone', 'guest_email']));
        $this->assertTrue(Schema::hasIndex('users', ['is_guest']));
        $this->assertTrue(Schema::hasColumn('storefront_settings', 'guest_checkout_enabled'));
        $this->assertTrue(Schema::hasTable('guest_shopping_sessions'));
    }

    public function test_guest_data_migration_records_both_conflicting_values_without_changing_behavior(): void
    {
        $tenant = Tenant::factory()->create();
        $storefront = app(StorefrontSettingsServiceInterface::class);
        $storefront->get((int) $tenant->id);
        DB::table('tenant_settings')->where('tenant_id', $tenant->id)->update(['allow_guest_checkout' => 0]);

        $migration = require module_path('Cart', 'Database/migrations/2026_11_23_080100_create_guest_checkout_setting_conflicts_table.php');
        $migration->down();
        $migration->up();

        $this->assertDatabaseHas('guest_checkout_setting_conflicts', [
            'tenant_id' => $tenant->id,
            'storefront_enabled' => 1,
            'legacy_enabled' => 0,
        ]);
        $this->assertDatabaseHas('tenant_settings', ['tenant_id' => $tenant->id, 'allow_guest_checkout' => 0]);
        $this->assertTrue($storefront->guestCheckoutPreference((int) $tenant->id));
    }

    public function test_duplicate_platform_flags_are_archived_and_the_migration_can_restore_them(): void
    {
        $migration = require module_path('Settings', 'Database/migrations/2026_11_23_080200_add_platform_scope_to_feature_flags_table.php');
        $migration->down();

        $base = ['key' => 'guest_wishlist', 'tenant_id' => null, 'is_enabled' => 0];
        $retainedId = DB::table('feature_flags')->insertGetId($base);
        $duplicateId = DB::table('feature_flags')->insertGetId(array_replace($base, ['is_enabled' => 1]));

        $migration->up();
        $this->assertDatabaseHas('feature_flags', ['id' => $retainedId, 'is_enabled' => 0]);
        $this->assertDatabaseMissing('feature_flags', ['id' => $duplicateId]);
        $this->assertDatabaseHas('feature_flag_duplicate_archive', ['id' => $duplicateId, 'key' => 'guest_wishlist', 'is_enabled' => 1]);
        $this->assertFalse(app(FeatureFlagServiceInterface::class)->isEnabled('guest_wishlist'));

        $migration->down();
        $this->assertDatabaseHas('feature_flags', ['id' => $duplicateId, 'tenant_id' => null, 'is_enabled' => 1]);
        $migration->up();
    }
}
