<?php

declare(strict_types=1);

namespace Modules\Coupon\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Coupon\App\Enums\CouponType;
use Modules\Coupon\App\Models\Coupon;
use Modules\Coupon\App\Models\CouponTranslation;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * Shared fixtures for the Coupon feature suite: two tenants, a platform
 * admin, a tenant admin per tenant, and a customer — the minimum needed to
 * exercise tenant isolation on every surface.
 */
abstract class CouponTestCase extends TestCase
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

        $this->tenantA = Tenant::create([
            'code' => 'CPN_A_'.$suffix,
            'email' => 'cpn-a-'.strtolower($suffix).'@example.test',
            'phone' => '+8700000001',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'CPN_B_'.$suffix,
            'email' => 'cpn-b-'.strtolower($suffix).'@example.test',
            'phone' => '+8700000002',
            'is_active' => 1,
        ]);

        $this->platformAdmin = Admin::create([
            'name' => 'Platform Admin',
            'username' => 'cpn_admin_'.strtolower($suffix),
            'email' => 'cpn.admin.'.strtolower($suffix).'@example.test',
            'phone' => '8700000003',
            'password' => 'Sup3rSecret!1',
            'role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id,
            'is_active' => 1,
        ]);

        $this->tenantAdminA = $this->makeTenantAdmin($this->tenantA, 'a', $suffix, '+8700000004');
        $this->tenantAdminB = $this->makeTenantAdmin($this->tenantB, 'b', $suffix, '+8700000005');

        $this->customerA = User::create([
            'name' => 'Customer A',
            'email' => 'cpn.customer.'.strtolower($suffix).'@example.test',
            'phone' => '+8700000006',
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
            'username' => 'cpn_tenant_'.$key.'_'.strtolower($suffix),
            'email' => 'cpn.tenant.'.$key.'.'.strtolower($suffix).'@example.test',
            'phone' => $phone,
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);
    }

    /**
     * Create a coupon with sensible defaults; override any column per test.
     */
    protected function makeCoupon(int $tenantId, array $overrides = []): Coupon
    {
        $coupon = Coupon::create(array_merge([
            'tenant_id' => $tenantId,
            'code' => 'SAVE'.random_int(1000, 9999),
            'type' => CouponType::PERCENTAGE->value,
            'value' => '10.00',
            'is_active' => 1,
            'is_stackable' => 1,
            'used_count' => 0,
            'first_order_only' => 0,
        ], $overrides));

        CouponTranslation::create([
            'coupon_id' => $coupon->id,
            'locale' => 'en',
            'name' => 'Coupon '.$coupon->id,
            'slug' => 'coupon-'.$coupon->id,
            'description' => 'Test coupon',
        ]);

        return $coupon->refresh();
    }

    /**
     * A valid tenant-surface create payload, locale-keyed like every other
     * translatable module's request.
     */
    protected function couponPayload(array $overrides = []): array
    {
        return array_merge([
            'en' => ['name' => 'Ten Percent Off', 'description' => 'Save 10%'],
            'ar' => ['name' => 'خصم عشرة بالمئة', 'description' => 'وفر ١٠٪'],
            'code' => 'SAVE10',
            'type' => CouponType::PERCENTAGE->value,
            'value' => 10,
            'is_active' => 1,
        ], $overrides);
    }
}
