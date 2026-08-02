<?php

declare(strict_types=1);

namespace Modules\Promotion\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Promotion\App\Enums\PromotionStatus;
use Modules\Promotion\App\Models\Promotion;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

/**
 * US7 — RBAC: tenant admins with custom roles are gated by the
 * promotions.* permission keys on every Tenant surface endpoint.
 */
class PromotionRBACTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = strtoupper(substr(md5(static::class), 0, 6));

        $this->tenant = Tenant::create([
            'code' => 'RBC_'.$suffix,
            'email' => 'rbc-'.strtolower($suffix).'@example.test',
            'phone' => '+8500000001',
            'is_active' => 1,
        ]);
    }

    public function test_admin_without_show_permission_gets_403_on_index(): void
    {
        $denied = $this->makeTenantAdmin(granted: false);

        $this->actingAs($denied, 'tenant-api')
            ->getJson('/api/tenant/v1/promotions')
            ->assertForbidden()
            ->assertJsonPath('statusCode', 403)
            ->assertJsonPath('success', false);
    }

    public function test_admin_with_show_permission_gets_200_on_index(): void
    {
        $granted = $this->makeTenantAdmin(granted: true, permissions: ['promotions.show']);

        $this->actingAs($granted, 'tenant-api')
            ->getJson('/api/tenant/v1/promotions')
            ->assertOk();
    }

    public function test_admin_without_create_permission_gets_403_on_store(): void
    {
        $denied = $this->makeTenantAdmin(granted: false);

        $this->actingAs($denied, 'tenant-api')
            ->postJson('/api/tenant/v1/promotions', $this->promotionPayload())
            ->assertForbidden();
    }

    public function test_admin_with_create_permission_can_store(): void
    {
        $granted = $this->makeTenantAdmin(granted: true, permissions: ['promotions.create']);

        $this->actingAs($granted, 'tenant-api')
            ->postJson('/api/tenant/v1/promotions', $this->promotionPayload())
            ->assertCreated();
    }

    public function test_admin_without_update_permission_gets_403_on_update(): void
    {
        $denied = $this->makeTenantAdmin(granted: false);
        $promotion = $this->makePromotion();

        $this->actingAs($denied, 'tenant-api')
            ->putJson('/api/tenant/v1/promotions/'.$promotion->id, ['name' => 'X'])
            ->assertForbidden();
    }

    public function test_admin_without_destroy_permission_gets_403_on_delete(): void
    {
        $denied = $this->makeTenantAdmin(granted: false);
        $promotion = $this->makePromotion();

        $this->actingAs($denied, 'tenant-api')
            ->deleteJson('/api/tenant/v1/promotions/'.$promotion->id)
            ->assertForbidden();
    }

    public function test_admin_without_update_permission_gets_403_on_activate(): void
    {
        $denied = $this->makeTenantAdmin(granted: false);
        $promotion = $this->makePromotion();

        $this->actingAs($denied, 'tenant-api')
            ->postJson('/api/tenant/v1/promotions/'.$promotion->id.'/activate')
            ->assertForbidden();
    }

    private function makeTenantAdmin(bool $granted, array $permissions = []): TenantAdmin
    {
        $role = TenantRole::create([
            'tenant_id' => $this->tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => $granted ? $permissions : [],
        ]);

        $suffix = strtolower(substr(md5(static::class.microtime().random_int(1, 9999)), 0, 6));

        return TenantAdmin::create([
            'tenant_id' => $this->tenant->id,
            'role_id' => $role->id,
            'name' => 'RBAC Admin',
            'username' => 'rbc_admin_'.$suffix,
            'email' => 'rbc-'.$suffix.'@example.test',
            'phone' => '+8500000099',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);
    }

    private function makePromotion(): Promotion
    {
        return Promotion::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'RBAC Promo',
            'type' => 'percentage_discount',
            'status' => PromotionStatus::DRAFT->value,
            'priority' => 0,
            'is_stackable' => true,
        ]);
    }

    private function promotionPayload(): array
    {
        return [
            'name' => 'RBAC Test Promo',
            'type' => 'percentage_discount',
            'priority' => 0,
            'is_stackable' => true,
        ];
    }
}
