<?php

declare(strict_types=1);

namespace Modules\Auth\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Imports\VendorAdminsImport;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Tests\TestCase;

class PhoneFirstIdentityTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_admin_can_sign_in_by_phone_without_email(): void
    {
        Admin::factory()->create(['email' => null, 'phone' => '201012345671', 'password' => 'PhoneFirst@123', 'is_active' => 1, 'blocked' => 0]);
        $this->postJson('/api/admin/v1/auth/login', ['identity' => '+201012345671', 'password' => 'PhoneFirst@123'])->assertOk()->assertJsonStructure(['data' => ['token']]);
    }

    public function test_email_containing_phone_digits_does_not_select_a_different_admin(): void
    {
        Admin::factory()->create(['email' => null, 'phone' => '201012345671', 'password' => 'PhoneFirst@123', 'is_active' => 1, 'blocked' => 0]);
        $owner = Admin::factory()->create(['email' => 'owner201012345671@example.test', 'phone' => '201012345679', 'password' => 'PhoneFirst@123', 'is_active' => 1, 'blocked' => 0]);
        $this->postJson('/api/admin/v1/auth/login', ['identity' => $owner->email, 'password' => 'PhoneFirst@123'])->assertOk()->assertJsonPath('data.admin.id', $owner->id);
    }

    public function test_tenant_admin_phone_identity_is_scoped_to_store(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'email' => null, 'phone' => '201012345672', 'password' => 'PhoneFirst@123', 'is_active' => 1, 'blocked' => 0]);
        $payload = ['identity' => '+201012345672', 'password' => 'PhoneFirst@123'];
        $this->postJson('/api/tenant/v1/auth/login', $payload, ['X-Tenant-ID' => $other->id])->assertUnauthorized();
        $this->postJson('/api/tenant/v1/auth/login', $payload, ['X-Tenant-ID' => $tenant->id])->assertOk()->assertJsonStructure(['data' => ['token']]);
    }

    public function test_vendor_admin_can_sign_in_by_phone_without_email(): void
    {
        $vendor = Vendor::factory()->create();
        VendorAdmin::factory()->forVendor($vendor->id)->create(['email' => null, 'phone' => '201012345673', 'password' => 'PhoneFirst@123', 'is_active' => 1, 'blocked' => 0]);
        $this->postJson('/api/vendor/v1/auth/login', ['identity' => '+201012345673', 'password' => 'PhoneFirst@123'])->assertOk()->assertJsonStructure(['data' => ['token']]);
    }

    public function test_vendor_staff_import_accepts_phone_without_email_and_keeps_vendor_scope(): void
    {
        $vendor = Vendor::factory()->create();
        $other = Vendor::factory()->create();
        $tenant = Tenant::factory()->create();
        TenantVendor::factory()->create(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id]);
        $actor = VendorAdmin::factory()->forVendor($vendor->id)->owner()->create();
        $import = new VendorAdminsImport(vendorId: $vendor->id, actorId: $actor->id, tenantId: $tenant->id);
        $import->collection(collect([collect([
            'vendor_id' => $other->id, 'name' => 'Phone Only Staff', 'email' => '',
            'phone' => '01000002222', 'password' => 'PhoneFirst@123', 'status' => '1',
        ])]));
        $this->assertSame(0, $import->getStats()['failed'], json_encode($import->getStats()['errors'], JSON_THROW_ON_ERROR));
        $this->assertDatabaseHas('vendor_admins', ['vendor_id' => $vendor->id, 'phone' => '201000002222', 'email' => null]);
    }
}
