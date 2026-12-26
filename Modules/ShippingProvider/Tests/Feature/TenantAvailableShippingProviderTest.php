<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Currency\App\Models\Currency;
use Modules\ShippingProvider\App\Contracts\ShippingProviderServiceInterface;
use Modules\ShippingProvider\App\Models\ProviderRateQuote;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;
use Modules\Tenant\Database\Factories\TenantFactory;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\TenantAdmin\Database\Factories\TenantAdminFactory;
use Tests\TestCase;

final class TenantAvailableShippingProviderTest extends TestCase
{
    use RefreshDatabase;

    public function test_shipping_provider_errors_distinguish_duplicate_from_missing_in_arabic(): void
    {
        $tenant = TenantFactory::new()->create();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $admin = TenantAdminFactory::new()->forTenant($tenant->id)->create(['role_id' => $role->id]);
        $provider = $this->provider('bound', 1);
        TenantShippingProvider::create(['tenant_id' => $tenant->id, 'provider_id' => $provider->id, 'is_active' => 1]);
        $url = '/api/tenant/v1/shipping-providers/';
        $this->actingAs($admin, 'tenant-api')->withHeader('Accept-Language', 'ar');
        $this->postJson($url.$provider->id.'/enable')->assertUnprocessable()
            ->assertJsonPath('success', false)->assertJsonPath('statusCode', 422)
            ->assertJsonPath('message', __('shippingprovider::app.tenant.shipping_providers.already-enabled', [], 'ar'));
        $this->postJson($url.'999999/enable')->assertNotFound()
            ->assertJsonPath('message', __('basemodule::app.not-found', [], 'ar'));
        $this->postJson($url.'999999/activate')->assertNotFound()
            ->assertJsonPath('message', __('shippingprovider::app.tenant.shipping_providers.not-enabled', [], 'ar'));
    }

    public function test_shipping_provider_errors_hide_unexpected_credential_failures(): void
    {
        $tenant = TenantFactory::new()->create();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $admin = TenantAdminFactory::new()->forTenant($tenant->id)->create(['role_id' => $role->id]);
        $this->mock(ShippingProviderServiceInterface::class)->shouldReceive('updateCredentials')->once()
            ->andThrow(new \RuntimeException('Credential not found: private-fixture'));

        $this->actingAs($admin, 'tenant-api')->putJson('/api/tenant/v1/shipping-providers/1/credentials', [
            'credentials' => ['token' => 'fixture-only'],
        ])->assertStatus(500)->assertJsonPath('statusCode', 500)->assertJsonPath('success', false)
            ->assertJsonPath('message', __('basemodule::app.something-went-wrong'))->assertDontSee('private-fixture');
    }

    public function test_provider_reads_validate_query_fields_without_overriding_store_or_page_limits(): void
    {
        $tenant = TenantFactory::new()->create();
        $other = TenantFactory::new()->create();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $admin = TenantAdminFactory::new()->forTenant($tenant->id)->create(['role_id' => $role->id]);
        $disabled = $this->provider('disabled-binding', 1);
        $enabled = $this->provider('enabled-binding', 1);
        $this->provider('no-binding', 1);
        TenantShippingProvider::create(['tenant_id' => $tenant->id, 'provider_id' => $disabled->id, 'is_active' => 0]);
        TenantShippingProvider::create(['tenant_id' => $tenant->id, 'provider_id' => $enabled->id, 'is_active' => 1]);
        TenantShippingProvider::create(['tenant_id' => $other->id, 'provider_id' => $enabled->id, 'is_active' => 0]);
        $url = '/api/tenant/v1/shipping-providers';
        $this->getJson($url.'?search[]=guess')->assertUnauthorized();
        $this->actingAs($admin, 'tenant-api');
        $this->getJson($url.'?search[]=guess&isActive=nope&dateRange[]=2026-11-14')->assertUnprocessable()
            ->assertJsonPath('success', false)->assertJsonPath('statusCode', 422)->assertJsonValidationErrors(['search', 'isActive', 'dateRange']);
        $this->getJson($url.'/available?perPage=zero&search[]=name')->assertUnprocessable()->assertJsonValidationErrors(['per_page', 'search']);
        $this->getJson($url.'?is_active=false&perPage=4&tenantId='.$other->id)->assertOk()
            ->assertJsonPath('data.pagination.per_page', 15)->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.data.0.provider.id', $disabled->id);
        $this->getJson($url.'/available?perPage=3&search=%20no-binding%20')->assertOk()
            ->assertJsonPath('data.pagination.per_page', 3)->assertJsonPath('data.pagination.total', 1);
        $this->getJson($url.'/available?per_page=999')->assertOk()->assertJsonPath('data.pagination.per_page', 100);
    }

    public function test_provider_reads_validate_quote_filter_aliases_and_confine_results_to_the_store(): void
    {
        $tenant = TenantFactory::new()->create();
        $other = TenantFactory::new()->create();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $admin = TenantAdminFactory::new()->forTenant($tenant->id)->create(['role_id' => $role->id]);
        $input = ['tenant_id' => $tenant->id, 'currency_id' => Currency::factory()->create()->id, 'amount' => '12.50'];
        $quote = ProviderRateQuote::create([...$input, 'provider_id' => $this->provider('selected', 1)->id]);
        ProviderRateQuote::create([...$input, 'tenant_id' => $other->id, 'provider_id' => $quote->provider_id]);
        ProviderRateQuote::create([...$input, 'provider_id' => $this->provider('ignored', 1)->id]);
        $url = '/api/tenant/v1/shipping-rate-quotes';
        $this->actingAs($admin, 'tenant-api');
        $this->getJson($url.'?provider_id[]=1&search[]=name&page=bad')->assertUnprocessable()
            ->assertJsonPath('statusCode', 422)->assertJsonValidationErrors(['providerId', 'search', 'page']);
        $day = $quote->created_at->toDateString();
        $this->getJson($url.'?provider_id='.$quote->provider_id.'&dateRange[]='.$day.'&dateRange[]='.$day.'&tenantId='.$other->id)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.data.0.id', $quote->id);
    }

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
            ->assertJsonPath('data.pagination.per_page', 100)
            ->assertJsonPath('data.data', [['id' => $available->id, 'name' => $available->name]]);

        $this->getJson('/api/tenant/v1/shipping-providers?search[]=bad')->assertForbidden();

        $this->postJson('/api/tenant/v1/shipping-providers/'.$available->id.'/enable', ['is_active' => false])
            ->assertCreated()
            ->assertJsonPath('data.provider.id', $available->id)
            ->assertJsonPath('data.provider.code', $available->code)
            ->assertJsonPath('data.is_active', 0)
            ->assertJsonMissingPath('data.credentials');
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

    public function test_rate_quote_detail_and_delete_use_the_authenticated_store(): void
    {
        $tenant = TenantFactory::new()->create();
        $other = TenantFactory::new()->create();
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['shipping-rate-quotes.create', 'shipping-rate-quotes.show', 'shipping-rate-quotes.destroy'],
        ]);
        $admin = TenantAdminFactory::new()->forTenant($tenant->id)->create(['role_id' => $role->id]);
        $provider = $this->provider('quote', 1);
        $currency = Currency::factory()->create(['code' => 'USD']);
        $input = ['tenant_id' => $other->id, 'provider_id' => $provider->id, 'currency_id' => $currency->id, 'amount' => '12.50'];
        $foreign = ProviderRateQuote::create($input);
        $url = '/api/tenant/v1/shipping-rate-quotes';
        $this->actingAs($admin, 'tenant-api');
        $id = $this->postJson($url, $input)
            ->assertCreated()
            ->assertJsonPath('data.tenant_id', $tenant->id)
            ->assertJsonPath('data.provider.code', $provider->code)
            ->assertJsonPath('data.currency_code', 'USD')
            ->json('data.id');

        $this->getJson($url.'/'.$id)->assertOk()
            ->assertJsonPath('data.provider.id', $provider->id)
            ->assertJsonPath('data.currency_code', 'USD')
            ->assertJsonPath('data.amount', '12.50')
            ->assertJsonMissingPath('data.shipment_tracking_number');
        $this->withHeader('Accept-Language', 'ar');
        $this->getJson($url.'/'.$foreign->id)->assertNotFound()->assertJsonPath('statusCode', 404);
        $this->deleteJson($url.'/'.$foreign->id)->assertNotFound()->assertJsonPath('statusCode', 404);
        $this->deleteJson($url.'/'.$id)->assertOk()->assertJsonPath('success', true);
        $this->deleteJson($url.'/'.$id)->assertNotFound();
        $this->assertDatabaseMissing('provider_rate_quotes', ['id' => $id]);
        $this->assertDatabaseHas('provider_rate_quotes', ['id' => $foreign->id, 'tenant_id' => $other->id]);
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
