<?php

declare(strict_types=1);

namespace Modules\Settings\Tests\Feature;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Settings\App\Contracts\FeatureFlagServiceInterface;
use Modules\Settings\App\Models\FeatureFlag;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * REQ-032-005 — tenant override wins over the platform-wide row, which wins
 * over the registry default.
 */
class FeatureFlagServiceTest extends TestCase
{
    use RefreshDatabase;

    private FeatureFlagServiceInterface $flags;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->flags = app(FeatureFlagServiceInterface::class);

        $this->tenantA = Tenant::create([
            'code' => 'FLAG_A',
            'email' => 'flag-a@example.test',
            'phone' => '+6000000001',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'FLAG_B',
            'email' => 'flag-b@example.test',
            'phone' => '+6000000002',
            'is_active' => 1,
        ]);

        $this->admin = Admin::create([
            'name' => 'Flag Admin',
            'username' => 'flag_admin',
            'email' => 'flag@example.test',
            'phone' => '6100000001',
            'password' => 'Sup3rSecret!1',
            'role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id,
            'is_active' => 1,
        ]);
    }

    public function test_tenant_override_wins_over_platform_default(): void
    {
        $this->flags->set('vendor_self_onboarding', false);
        $this->flags->set('vendor_self_onboarding', true, $this->tenantA->id);

        $this->assertTrue($this->flags->isEnabled('vendor_self_onboarding', $this->tenantA->id));
        $this->assertFalse($this->flags->isEnabled('vendor_self_onboarding', $this->tenantB->id));
        $this->assertFalse($this->flags->isEnabled('vendor_self_onboarding'));
    }

    public function test_falls_back_to_registry_default_when_no_row_exists(): void
    {
        // `product_reviews` defaults to true, `loyalty_program` to false.
        $this->assertTrue($this->flags->isEnabled('product_reviews', $this->tenantA->id));
        $this->assertFalse($this->flags->isEnabled('loyalty_program', $this->tenantA->id));
    }

    /**
     * A typo'd key must never read as enabled — failing open on a gate would
     * expose an unreleased feature.
     */
    public function test_unregistered_flag_is_never_enabled(): void
    {
        $this->assertFalse($this->flags->isEnabled('no_such_flag', $this->tenantA->id));
    }

    /**
     * Repeated writes retain the same platform row.
     */
    public function test_platform_wide_row_is_never_duplicated(): void
    {
        $this->flags->set('guest_wishlist', true);
        $this->flags->set('guest_wishlist', false);
        $this->flags->set('guest_wishlist', true);

        $this->assertSame(
            1,
            FeatureFlag::where('key', 'guest_wishlist')
                ->whereNull('tenant_id')
                ->count()
        );
        $this->assertTrue($this->flags->isEnabled('guest_wishlist'));
    }

    public function test_flip_is_visible_immediately_after_the_write(): void
    {
        $this->assertFalse($this->flags->isEnabled('loyalty_program', $this->tenantA->id));

        $this->flags->set('loyalty_program', true, $this->tenantA->id);

        $this->assertTrue($this->flags->isEnabled('loyalty_program', $this->tenantA->id));
    }

    public function test_admin_list_preserves_retired_flags_for_reference(): void
    {
        $this->flags->set('guest_wishlist', true, (int) $this->tenantA->id);

        $this->actingAs($this->admin, 'admin-api')
            ->getJson('/api/admin/v1/settings/feature-flags')
            ->assertOk()
            ->assertJsonPath('data.data.0.key', 'guest_wishlist')
            ->assertJsonPath('data.data.0.scope', 'tenant')
            ->assertJsonPath('data.data.0.is_enabled', true)
            ->assertJsonPath('data.data.0.status', 'retired')
            ->assertJsonPath('data.data.0.writable', false)
            ->assertJsonPath('data.pagination.mode', 'offset');
    }

    public function test_admin_endpoint_rejects_an_unregistered_flag(): void
    {
        $this->actingAs($this->admin, 'admin-api')
            ->putJson('/api/admin/v1/settings/feature-flags/no_such_flag', ['is_enabled' => true])
            ->assertStatus(422);
    }

    public function test_flag_endpoints_require_authentication(): void
    {
        $this->getJson('/api/admin/v1/settings/feature-flags')->assertUnauthorized();
        $this->putJson('/api/admin/v1/settings/feature-flags/platform/guest_wishlist', ['is_enabled' => true])->assertUnauthorized();
    }

    public function test_explicit_scope_and_legacy_flag_routes_reject_retired_writes(): void
    {
        $base = '/api/admin/v1/settings/feature-flags';
        $this->actingAs($this->admin, 'admin-api');
        $this->flags->set('guest_wishlist', false);
        $this->flags->set('guest_wishlist', true, (int) $this->tenantA->id);

        $this->putJson($base.'/tenants/'.$this->tenantA->id.'/guest_wishlist', ['is_enabled' => false])
            ->assertStatus(410)->assertJsonPath('errors.code', 'feature_flag_retired');

        $this->putJson($base.'/guest_wishlist', ['is_enabled' => true])
            ->assertStatus(410);

        $this->putJson($base.'/guest_wishlist', ['is_enabled' => true, 'tenant_id' => null])
            ->assertStatus(410);

        $this->putJson($base.'/platform/guest_wishlist', ['is_enabled' => true])->assertStatus(410);

        $this->assertTrue($this->flags->isEnabled('guest_wishlist', $this->tenantA->id));
        $this->assertFalse($this->flags->isEnabled('guest_wishlist', $this->tenantB->id));
    }

    public function test_scoped_flag_writes_still_refuse_body_targets(): void
    {
        $base = '/api/admin/v1/settings/feature-flags';
        $this->actingAs($this->admin, 'admin-api');
        $this->putJson($base.'/platform/guest_wishlist', ['is_enabled' => true, 'tenant_id' => null])
            ->assertUnprocessable()->assertJsonValidationErrors(['tenant_id']);
        $this->putJson($base.'/tenants/'.$this->tenantA->id.'/guest_wishlist', ['is_enabled' => true, 'tenant_id' => $this->tenantB->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['tenant_id']);
    }

    public function test_flag_write_routes_deny_read_only_admins(): void
    {
        $role = Role::create([
            'permission_type' => Role::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['settings.feature-flags.show'],
        ]);
        $readOnlyAdmin = Admin::factory()->create(['role_id' => $role->id]);
        $base = '/api/admin/v1/settings/feature-flags';

        $this->actingAs($readOnlyAdmin, 'admin-api')->getJson($base)->assertOk();
        $this->putJson($base.'/platform/guest_wishlist', ['is_enabled' => true])->assertForbidden();
        $this->putJson($base.'/tenants/'.$this->tenantA->id.'/guest_wishlist', ['is_enabled' => true])->assertForbidden();
        $this->putJson($base.'/guest_wishlist', ['is_enabled' => true])->assertForbidden();
    }

    public function test_platform_flag_scope_is_unique_at_the_database_boundary(): void
    {
        $this->flags->set('guest_wishlist', true);

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('feature_flags')->insert(['key' => 'guest_wishlist', 'is_enabled' => 0, 'tenant_id' => null]);
    }
}
