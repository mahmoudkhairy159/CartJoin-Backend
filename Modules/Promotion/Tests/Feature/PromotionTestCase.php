<?php

declare(strict_types=1);

namespace Modules\Promotion\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Promotion\App\Enums\PromotionStatus;
use Modules\Promotion\App\Models\Promotion;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * Shared fixtures for the Promotion feature suite: two tenants, a platform
 * admin, a tenant admin per tenant, and a customer — the minimum needed to
 * exercise tenant isolation on every surface.
 */
abstract class PromotionTestCase extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenantA;

    protected Tenant $tenantB;

    protected Admin $platformAdmin;

    protected TenantAdmin $tenantAdminA;

    protected TenantAdmin $tenantAdminB;

    protected User $customerA;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = strtoupper(substr(md5(static::class), 0, 6));

        // Burn a few tenant ids up front so tenant ids and tenant-admin ids can
        // never coincide. Without this the suite silently passes even when the
        // code confuses the authenticated admin's id with its tenant_id.
        foreach (range(1, 3) as $filler) {
            Tenant::create([
                'code' => 'PRM_FILL'.$filler.'_'.$suffix,
                'email' => 'prm-fill'.$filler.'-'.strtolower($suffix).'@example.test',
                'phone' => '+88000900'.$filler,
                'is_active' => 1,
            ]);
        }

        $this->tenantA = Tenant::create([
            'code' => 'PRM_A_'.$suffix,
            'email' => 'prm-a-'.strtolower($suffix).'@example.test',
            'phone' => '+8800000001',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'PRM_B_'.$suffix,
            'email' => 'prm-b-'.strtolower($suffix).'@example.test',
            'phone' => '+8800000002',
            'is_active' => 1,
        ]);

        $this->platformAdmin = Admin::create([
            'name' => 'Platform Admin',
            'username' => 'prm_admin_'.strtolower($suffix),
            'email' => 'prm.admin.'.strtolower($suffix).'@example.test',
            'phone' => '8800000003',
            'password' => 'Sup3rSecret!1',
            'role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id,
            'is_active' => 1,
        ]);

        $this->tenantAdminA = $this->makeTenantAdmin($this->tenantA, 'a', $suffix, '+8800000004');
        $this->tenantAdminB = $this->makeTenantAdmin($this->tenantB, 'b', $suffix, '+8800000005');

        $this->customerA = User::create([
            'name' => 'Customer A',
            'email' => 'prm.customer.'.strtolower($suffix).'@example.test',
            'phone' => '+8800000006',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'tenant_id' => $this->tenantA->id,
        ]);
    }

    private function makeTenantAdmin(Tenant $tenant, string $key, string $suffix, string $phone): TenantAdmin
    {
        return TenantAdmin::create([
            'tenant_id' => $tenant->id,
            'role_id' => TenantRole::create([
                'tenant_id' => $tenant->id,
                'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
            ])->id,
            'name' => 'Tenant '.strtoupper($key).' Admin',
            'username' => 'prm_tenant_'.$key.'_'.strtolower($suffix),
            'email' => 'prm.tenant.'.$key.'.'.strtolower($suffix).'@example.test',
            'phone' => $phone,
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);
    }

    /**
     * Create a promotion with sensible defaults; override any column per test.
     */
    protected function makePromotion(int $tenantId, array $overrides = []): Promotion
    {
        $promotion = Promotion::create(array_merge([
            'tenant_id' => $tenantId,
            'name' => 'Test Promotion '.random_int(1000, 9999),
            'type' => 'percentage_discount',
            'status' => PromotionStatus::DRAFT->value,
            'priority' => 0,
            'is_stackable' => true,
        ], $overrides));

        return $promotion->refresh();
    }

    /**
     * A valid tenant-surface create payload.
     */
    protected function promotionPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Summer Sale',
            'type' => 'percentage_discount',
            'priority' => 0,
            'is_stackable' => true,
            'starts_at' => now()->toDateTimeString(),
            'ends_at' => now()->addDays(30)->toDateTimeString(),
            'rules' => [
                [
                    'condition_type' => 'cart_total_above',
                    'payload_json' => ['threshold' => '100.00'],
                ],
            ],
            'rewards' => [
                [
                    'reward_type' => 'percentage_off',
                    'payload_json' => ['value' => '10.00'],
                ],
            ],
        ], $overrides);
    }
}
