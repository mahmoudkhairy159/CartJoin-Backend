<?php

declare(strict_types=1);

namespace Modules\Settings\Tests\Feature;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * Retired feature flags remain available to platform administrators as an archive.
 */
class FeatureFlagServiceTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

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

    public function test_flag_list_rejects_malformed_search_and_page_after_authentication(): void
    {
        $path = '/api/admin/v1/settings/feature-flags';
        $this->getJson($path.'?page=0')->assertUnauthorized();
        $this->actingAs($this->admin, 'admin-api')->getJson($path.'?search[]=a&page=0&perPage=bad')
            ->assertUnprocessable()->assertJsonValidationErrors(['search', 'page', 'per_page']);
        $this->getJson($path.'?perPage=250')->assertOk()->assertJsonPath('data.pagination.per_page', 100);
        $this->getJson($path)->assertOk()->assertJsonPath('data.pagination.per_page', 20);
    }

    public function test_admin_list_preserves_retired_flags_for_reference(): void
    {
        $this->insertFlag(true, (int) $this->tenantA->id);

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
        $this->insertFlag(false);
        $this->insertFlag(true, (int) $this->tenantA->id);

        $this->putJson($base.'/tenants/'.$this->tenantA->id.'/guest_wishlist', ['is_enabled' => false])
            ->assertStatus(410)->assertJsonPath('errors.code', 'feature_flag_retired');

        $this->putJson($base.'/guest_wishlist', ['is_enabled' => true])
            ->assertStatus(410);

        $this->putJson($base.'/guest_wishlist', ['is_enabled' => true, 'tenant_id' => null])
            ->assertStatus(410);

        $this->putJson($base.'/platform/guest_wishlist', ['is_enabled' => true])->assertStatus(410);

        $this->assertDatabaseHas('feature_flags', ['key' => 'guest_wishlist', 'tenant_id' => $this->tenantA->id, 'is_enabled' => 1]);
        $this->assertDatabaseHas('feature_flags', ['key' => 'guest_wishlist', 'tenant_id' => null, 'is_enabled' => 0]);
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
        $this->insertFlag(true);

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('feature_flags')->insert(['key' => 'guest_wishlist', 'is_enabled' => 0, 'tenant_id' => null]);
    }

    private function insertFlag(bool $enabled, ?int $tenantId = null): void
    {
        DB::table('feature_flags')->insert(['key' => 'guest_wishlist', 'is_enabled' => (int) $enabled, 'tenant_id' => $tenantId]);
    }
}
