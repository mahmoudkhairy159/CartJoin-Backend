<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

final class PaymentGatewayQueryTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/tenant/v1/payment-gateways';

    public function test_gateway_query_validates_after_authentication(): void
    {
        $url = self::URL.'?search[]=private&provider=unknown&is_active=maybe&page=0&perPage[]=10';
        $this->getJson($url)->assertUnauthorized();
        $this->staff();
        $this->getJson($url)->assertUnprocessable()
            ->assertJsonValidationErrors(['search', 'provider', 'isActive', 'page', 'per_page'])
            ->assertJsonPath('success', false)->assertJsonPath('statusCode', 422);
        $this->getJson(self::URL.'?provider[]=paymob&isActive[]=false&search='.str_repeat('x', 501))
            ->assertUnprocessable()->assertJsonValidationErrors(['search', 'provider', 'isActive']);
        $this->getJson(self::URL.'?provider=1')->assertUnprocessable()->assertJsonValidationErrors(['provider']);
    }

    public function test_gateway_query_uses_provider_names_with_true_and_false_filters_and_tenant_scope(): void
    {
        $tenant = $this->staff();
        $other = Tenant::factory()->create();
        $inactive = PaymentGateway::factory()->cod()->create(['tenant_id' => $tenant->id, 'is_active' => false]);
        $active = PaymentGateway::factory()->paymob()->create(['tenant_id' => $tenant->id, 'is_active' => true]);
        PaymentGateway::factory()->cod()->create(['tenant_id' => $other->id, 'is_active' => false]);

        $this->getJson(self::URL.'?tenantId='.$other->id)->assertOk()
            ->assertJsonPath('data.pagination.total', 2)->assertJsonPath('data.pagination.per_page', 15);
        foreach (['false', 'off', 'no', '0'] as $flag) {
            $this->getJson(self::URL.'?is_active='.$flag.'&perPage=250')->assertOk()
                ->assertJsonPath('data.pagination.per_page', 100)->assertJsonPath('data.pagination.total', 1)
                ->assertJsonPath('data.data.0.id', $inactive->id);
        }
        $this->getJson(self::URL.'?isActive=yes&provider=paymob&search=PAYMOB')->assertOk()
            ->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.data.0.id', $active->id);
        $this->getJson(self::URL.'?provider=cod&isActive=true')->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->getJson(self::URL.'?provider=system_credit')->assertOk()->assertJsonPath('data.pagination.total', 0);
    }

    private function staff(): Tenant
    {
        $tenant = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $this->actingAs(TenantAdmin::factory()->forTenant($tenant->id)->create(['role_id' => $role->id]), 'tenant-api');

        return $tenant;
    }
}
