<?php

declare(strict_types=1);

namespace Modules\Settings\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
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
     * Only ONE platform-wide row may exist per key. The unique index cannot
     * enforce this (NULLs are distinct in SQL), so the repository does.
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

    public function test_admin_endpoints_list_and_flip_flags(): void
    {
        $this->actingAs($this->admin, 'admin-api')
            ->putJson('/api/admin/v1/settings/feature-flags/guest_wishlist', [
                'is_enabled' => true,
                'tenant_id' => $this->tenantA->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.scope', 'tenant')
            ->assertJsonPath('data.is_enabled', true);

        $this->actingAs($this->admin, 'admin-api')
            ->getJson('/api/admin/v1/settings/feature-flags')
            ->assertOk()
            ->assertJsonPath('data.data.0.key', 'guest_wishlist')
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
    }
}
