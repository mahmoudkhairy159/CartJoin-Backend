<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Refund\App\Contracts\RefundDetailReadInterface;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Exceptions\InvalidRefundTransitionException;
use Modules\Refund\App\Http\Resources\User\Refund\RefundResource as BuyerRefundResource;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\Tests\Feature\Concerns\BuildsRefundFixtures;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use PHPUnit\Framework\Attributes\TestWith;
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

    #[TestWith(['/preview', 'refunds.show'])]
    #[TestWith(['', 'refunds.create'])]
    public function test_tenant_refund_validates_positive_decimal_strings_before_allocation(string $suffix, string $permission): void
    {
        $this->actingAs($this->adminWithPermission($permission), 'tenant-api');
        $order = $this->createOrder('10.00');
        $items = $this->createOrderItems($order, [['line_total' => '10.00']]);
        $this->createPaidPayment($order, '10.00');
        $url = "/api/tenant/v1/orders/{$order->id}/refunds".$suffix;
        $payload = ['lines' => $this->linePayload($items)];
        if ($suffix === '') {
            $payload['idempotency_key'] = 'padded-refund';
        }

        foreach (['00', '000.0', '00.00', '0', '0.00', '-1', '0.001', '1e0', 1] as $amount) {
            $this->postJson($url, $payload + ['amount' => $amount])
                ->assertUnprocessable()
                ->assertJsonPath('success', false)
                ->assertJsonPath('statusCode', 422)
                ->assertJsonValidationErrors('amount')
                ->assertJsonCount(1, 'errors');
        }
        $this->assertDatabaseCount('refunds', 0);

        $response = $this->postJson($url, $payload + ['amount' => '00.01']);
        if ($suffix === '/preview') {
            $response->assertOk()->assertJsonCount(1, 'data.legs');
            self::assertSame(0, bccomp($response->json('data.legs.0.amount'), '0.01', 2));
            $this->assertDatabaseCount('refunds', 0);
        } else {
            $response->assertCreated()->assertJsonCount(1, 'data');
            self::assertSame(0, bccomp($response->json('data.0.amount'), '0.01', 2));
            $this->assertDatabaseCount('refunds', 1);
        }
    }

    public function test_replaying_a_split_refund_reads_all_leg_items_once_and_preserves_allocations(): void
    {
        $actor = $this->adminWithPermission('refunds.create');
        $order = $this->createOrder('100.00');
        $items = $this->createOrderItems($order, [['line_total' => '100.00']]);
        $this->createPaidPayment($order, '40.00');
        $this->createPaidPayment($order, '60.00', PaymentGatewayProvider::BANK_TRANSFER);
        $lines = $this->linePayload($items);
        $legs = app(RefundServiceInterface::class)->initiate(
            $order, $lines, '100.00', $actor, idempotencyKey: 'split-replay',
        );

        $this->actingAs($actor, 'tenant-api');
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $response = $this->postJson("/api/tenant/v1/orders/{$order->id}/refunds", [
                'lines' => $lines,
                'amount' => '100.00',
                'idempotency_key' => 'split-replay',
            ])->assertCreated()->assertJsonCount(2, 'data');
            $reads = array_filter(
                DB::getQueryLog(),
                static fn (array $query): bool => preg_match('/^select .* from ["\x60]?refund_items\b/i', $query['query']) === 1,
            );
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        self::assertEqualsCanonicalizing(array_column($legs, 'id'), array_column($response->json('data'), 'id'));
        self::assertEqualsCanonicalizing(['40.00', '60.00'], array_column($response->json('data'), 'amount'));
        foreach ($response->json('data') as $leg) {
            self::assertCount(1, $leg['items']);
            self::assertSame($items[0]->id, $leg['items'][0]['order_item_id']);
            self::assertSame($leg['amount'], $leg['items'][0]['amount']);
            self::assertArrayNotHasKey('status_history', $leg);
        }
        self::assertCount(1, $reads);
    }

    public function test_tenant_and_buyer_details_keep_their_own_line_and_history_visibility(): void
    {
        $order = $this->createOrder('12.00');
        $items = $this->createOrderItems($order, [['line_total' => '12.00', 'product_id' => 733]]);
        $this->createPaidPayment($order, '12.00');
        $service = app(RefundServiceInterface::class);
        [$refund] = $service->initiate($order, $this->linePayload($items), '12.00', $this->makeTenantAdmin());

        $buyer = $service->findForUser($order->user_id, $this->tenantId, $refund->id);
        self::assertNotNull($buyer);
        $body = (new BuyerRefundResource($buyer))->resolve();
        self::assertSame($items[0]->id, $body['items'][0]['order_item_id']);
        self::assertArrayNotHasKey('product_id', $body['items'][0]);
        self::assertArrayNotHasKey('status_history', $body);
        self::assertArrayNotHasKey('settlement_reference', $body);
        self::assertNull($service->findForUser($order->user_id + 1, $this->tenantId, $refund->id));
        self::assertNull($service->findForUser($order->user_id, $this->tenantId + 1, $refund->id));

        $this->actingAs($this->adminWithPermission('refunds.show'), 'tenant-api')
            ->getJson('/api/tenant/v1/refunds/'.$refund->id)
            ->assertOk()
            ->assertJsonPath('data.items.0.product_id', 733)
            ->assertJsonPath('data.status_history.0.to_status', RefundStatus::MANUAL_PENDING->value)
            ->assertJsonMissingPath('data.settlement_proof_path');
    }

    public function test_mixed_tenant_legs_are_rejected_before_any_items_are_loaded(): void
    {
        $first = (new Refund)->forceFill(['id' => 1, 'tenant_id' => $this->tenantId, 'order_id' => 7]);
        $foreign = (new Refund)->forceFill(['id' => 2, 'tenant_id' => $this->tenantId + 1, 'order_id' => 7]);
        $this->expectException(ModelNotFoundException::class);
        try {
            app(RefundDetailReadInterface::class)->createdForOrder(7, [$first, $foreign]);
        } finally {
            self::assertFalse($first->relationLoaded('items'));
        }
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
