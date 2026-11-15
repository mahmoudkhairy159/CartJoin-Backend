<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Refund\Tests\Feature\Concerns\BuildsRefundFixtures;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

class RefundServiceTest extends TestCase
{
    use BuildsRefundFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRefundFixtures();
    }

    public function test_tenant_refund_routes_require_auth(): void
    {
        $this->getJson('/api/tenant/v1/refunds')->assertUnauthorized();
        $this->postJson('/api/tenant/v1/orders/1/refunds', [])->assertUnauthorized();
        $this->postJson('/api/tenant/v1/refunds/1/settle')->assertUnauthorized();
    }

    public function test_wallet_method_creates_a_succeeded_wallet_destination_refund(): void
    {
        // Wallet is a live, supported destination — replaces the stale
        // feature-unavailable expectation (TEST-001).
        $role = TenantRole::create([
            'tenant_id' => $this->tenantId,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['refunds.create'],
        ]);
        $admin = TenantAdmin::factory()->create([
            'tenant_id' => $this->tenantId,
            'role_id' => $role->id,
        ]);
        $token = auth('tenant-api')->login($admin);

        $order = $this->createOrder('12.00');
        $items = $this->createOrderItems($order, [['line_total' => '12.00']]);
        $this->createPaidPayment($order, '12.00');

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson("/api/tenant/v1/orders/{$order->id}/refunds", [
                'lines' => $this->linePayload($items),
                'amount' => '12.00',
                'method' => 'wallet',
            ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.0.destination', 2);
    }
}
