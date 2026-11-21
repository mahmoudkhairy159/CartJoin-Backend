<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Exceptions\InvalidRefundTransitionException;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\Tests\Feature\Concerns\BuildsRefundFixtures;
use Modules\Tenant\App\Models\Tenant;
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
        $this->postJson('/api/tenant/v1/refunds/1/verify')->assertUnauthorized();
    }

    public function test_tenant_refund_verification_checks_permission_and_returns_missing_refunds_as_not_found(): void
    {
        $url = '/api/tenant/v1/refunds/1/verify';

        $this->actingAs($this->adminWithPermission('refunds.show'), 'tenant-api')
            ->postJson($url)->assertForbidden();
        $this->actingAs($this->adminWithPermission('refunds.settle'), 'tenant-api')
            ->postJson($url)->assertNotFound();
    }

    public function test_wallet_method_creates_a_succeeded_wallet_destination_refund(): void
    {
        $admin = $this->adminWithPermission('refunds.create');
        $token = auth('tenant-api')->login($admin);

        $order = $this->createOrder('12.00');
        $items = $this->createOrderItems($order, [['line_total' => '12.00']]);
        $this->createPaidPayment($order, '12.00');

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson("/api/tenant/v1/orders/{$order->id}/refunds", [
                'lines' => $this->linePayload($items),
                'amount' => '12.00',
                'method' => 'wallet',
                'idempotency_key' => 'wallet-refund-test',
            ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.0.destination', 2);
    }

    /**
     * BE-1: the standalone refund create endpoint requires an idempotency
     * key. It used to be optional, so a double-click allocated and paid the
     * refund twice with no replay protection at all.
     */
    public function test_tenant_refund_create_requires_an_idempotency_key(): void
    {
        $admin = $this->adminWithPermission('refunds.create');
        $token = auth('tenant-api')->login($admin);

        $order = $this->createOrder('40.00');
        $items = $this->createOrderItems($order, [['line_total' => '40.00']]);
        $this->createPaidPayment($order, '40.00');

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson("/api/tenant/v1/orders/{$order->id}/refunds", [
                'lines' => $this->linePayload($items),
                'amount' => '10.00',
            ]);

        $response->assertStatus(422);
        $response->assertJsonPath('success', false);
        $response->assertJsonPath('statusCode', 422);
        $response->assertJsonStructure(['errors' => ['idempotency_key']]);
        self::assertSame(0, Refund::query()->count());
    }

    /**
     * BE-1: a provider refund reference is unique per payment at the
     * database level — the pre-existing code check is no longer the only
     * guard. NULL references (undispatched legs) stay allowed.
     */
    public function test_duplicate_provider_refund_id_on_one_payment_is_rejected_by_the_database(): void
    {
        $order = $this->createOrder('100.00');
        $payment = $this->createPaidPayment($order, '100.00');

        Refund::factory()->create([
            'tenant_id' => $this->tenantId,
            'order_id' => $order->id,
            'payment_id' => $payment->id,
            'currency_id' => 1,
            'status' => RefundStatus::SUCCEEDED,
            'provider_refund_id' => 'prv-1',
            'amount' => '10.00',
        ]);

        $this->expectException(QueryException::class);
        Refund::factory()->create([
            'tenant_id' => $this->tenantId,
            'order_id' => $order->id,
            'payment_id' => $payment->id,
            'currency_id' => 1,
            'status' => RefundStatus::SUCCEEDED,
            'provider_refund_id' => 'prv-1',
            'amount' => '10.00',
        ]);
    }

    public function test_null_provider_refund_id_rows_stay_allowed_per_payment(): void
    {
        $order = $this->createOrder('100.00');
        $payment = $this->createPaidPayment($order, '100.00');

        $first = Refund::factory()->create([
            'tenant_id' => $this->tenantId,
            'order_id' => $order->id,
            'payment_id' => $payment->id,
            'currency_id' => 1,
            'provider_refund_id' => null,
            'amount' => '10.00',
        ]);
        $second = Refund::factory()->create([
            'tenant_id' => $this->tenantId,
            'order_id' => $order->id,
            'payment_id' => $payment->id,
            'currency_id' => 1,
            'provider_refund_id' => null,
            'amount' => '10.00',
        ]);

        self::assertNotNull($first->refresh()->id);
        self::assertNotNull($second->refresh()->id);
    }

    /**
     * BE-1: withdraw() must carry the tenant predicate in its row-lock
     * query, like settle()/markSucceeded() do. A forged model whose
     * tenant_id does not match the row's own tenant must fail the locked
     * lookup instead of withdrawing the row — that is exactly what the
     * predicate defends against.
     */
    public function test_withdraw_lock_query_requires_the_matching_tenant(): void
    {
        $service = app(RefundServiceInterface::class);
        $order = $this->createOrder('50.00');
        $items = $this->createOrderItems($order, [['line_total' => '50.00']]);
        $this->createPaidPayment($order, '50.00');
        $refunds = $service->initiate($order, $this->linePayload($items), '50.00',
            $this->makeTenantAdmin(), 'gateway', reason: 'test', idempotencyKey: 'wd-test');
        /** @var Refund $refund */
        $refund = $refunds[0]->fresh();
        self::assertSame(RefundStatus::MANUAL_PENDING, $refund->status);

        $otherTenant = Tenant::factory()->create();
        $forged = new Refund;
        $forged->forceFill([
            'id' => $refund->id,
            'tenant_id' => $otherTenant->id,
            'status' => RefundStatus::MANUAL_PENDING,
        ]);

        $this->expectException(InvalidRefundTransitionException::class);
        $service->withdraw($forged, $this->makeTenantAdmin(), 'forged-tenant');
    }

    /**
     * BE-1: per_page is capped at 100 on every list surface. A client
     * asking for 1000 rows used to get exactly that.
     */
    public function test_tenant_refund_list_caps_per_page_at_100(): void
    {
        $admin = $this->adminWithPermission('refunds.show');
        $token = auth('tenant-api')->login($admin);

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/tenant/v1/refunds?per_page=1000');

        $response->assertOk();
        self::assertSame(100, $response->json('data.pagination.per_page'));
    }

    private function adminWithPermission(string $permission): TenantAdmin
    {
        $role = TenantRole::create([
            'tenant_id' => $this->tenantId,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => [$permission],
        ]);

        return TenantAdmin::factory()->create([
            'tenant_id' => $this->tenantId,
            'role_id' => $role->id,
        ]);
    }
}
