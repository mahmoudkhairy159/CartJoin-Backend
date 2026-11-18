<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;
use Modules\Tenant\Database\Factories\TenantFactory;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\TenantAdmin\Database\Factories\TenantAdminFactory;
use Tests\TestCase;

final class TenantAvailableShippingProviderTest extends TestCase
{
    use RefreshDatabase;

    public function test_connector_only_lists_active_providers_not_already_bound_to_its_store(): void
    {
        $tenant = TenantFactory::new()->create();
        $otherTenant = TenantFactory::new()->create();
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['shipping-providers.enable'],
        ]);
        $admin = TenantAdminFactory::new()->forTenant($tenant->id)->create(['role_id' => $role->id]);
        $available = $this->provider('available', 1);
        $connected = $this->provider('connected', 1);
        $this->provider('disabled', 0);

        TenantShippingProvider::create([
            'tenant_id' => $tenant->id,
            'provider_id' => $connected->id,
            'is_active' => 0,
        ]);
        TenantShippingProvider::create([
            'tenant_id' => $otherTenant->id,
            'provider_id' => $available->id,
            'is_active' => 1,
        ]);

        $this->actingAs($admin, 'tenant-api')
            ->getJson('/api/tenant/v1/shipping-providers/available?search=Picker')
            ->assertOk()
            ->assertJsonPath('data.data', [['id' => $available->id, 'name' => $available->name]]);

        $this->postJson('/api/tenant/v1/shipping-providers/'.$available->id.'/enable', ['is_active' => false])
            ->assertCreated();
        $this->assertDatabaseHas('tenant_shipping_providers', [
            'tenant_id' => $tenant->id,
            'provider_id' => $available->id,
            'is_active' => 0,
        ]);
    }

    public function test_vendor_label_policy_requires_its_own_permission_and_stays_within_the_store(): void
    {
        $tenant = TenantFactory::new()->create();
        $provider = $this->provider('policy', 1);
        $binding = TenantShippingProvider::create(['tenant_id' => $tenant->id, 'provider_id' => $provider->id, 'is_active' => 1]);
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM, 'permissions' => ['shipping-providers.enable']]);
        $admin = TenantAdminFactory::new()->forTenant($tenant->id)->create(['role_id' => $role->id]);
        $this->actingAs($admin, 'tenant-api');
        $url = '/api/tenant/v1/shipping-providers/'.$provider->id.'/vendor-label-policy';
        $this->putJson($url, ['enabled' => true])->assertForbidden();
        $role->update(['permissions' => ['shipping-providers.vendor-labels']]);
        $admin->unsetRelation('role');
        $this->putJson($url, ['enabled' => true])->assertOk();
        self::assertSame(1, (int) $binding->fresh()->vendor_label_purchase_enabled);
        $this->putJson($url, ['enabled' => false])->assertOk();
        self::assertSame(0, (int) $binding->fresh()->vendor_label_purchase_enabled);
        $this->putJson($url, [])->assertUnprocessable();
        $otherProvider = $this->provider('other-policy', 1);
        $other = TenantFactory::new()->create();
        TenantShippingProvider::create(['tenant_id' => $other->id, 'provider_id' => $otherProvider->id, 'is_active' => 1]);
        $this->putJson('/api/tenant/v1/shipping-providers/'.$otherProvider->id.'/vendor-label-policy', ['enabled' => true])->assertNotFound();
    }

    private function provider(string $code, int $status): ShippingProvider
    {
        return ShippingProvider::create([
            'code' => 'picker-'.$code,
            'name' => 'Picker '.$code,
            'status' => $status,
        ]);
    }
}
