<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Cart\App\Contracts\ShippingEstimatorInterface;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;
use Modules\Cart\App\Models\GuestShoppingSession;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Models\InventoryReservation;
use Modules\Invoice\App\Contracts\PaymentInitiatorInterface;
use Modules\Invoice\App\DTOs\PaymentInitiationResult;
use Modules\Invoice\App\Models\Invoice;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * HTTP-level contract for `POST /api/user/v1/checkout`, which Modules/Invoice
 * now owns (it moved here from Modules/Order together with CheckoutService —
 * one checkout is one umbrella invoice over N vendor-split child orders).
 *
 * These tests previously lived in Modules\Order\Tests\Feature\OrderControllerTest;
 * that class keeps only the tenant/admin/vendor Order guard assertions.
 */
class CheckoutControllerTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(ShippingEstimatorInterface::class)
            ->shouldReceive('estimate')->andReturn([['id' => 1, 'cost' => '0.00']]);

        // Checkout reads the tenant from TenantContextInterface, which only
        // InitializeCurrentTenant populates — and that middleware is a no-op
        // while the tenancy rollback switch is off (the test env default).
        config()->set('tenancy.enabled', true);

        $this->tenant = Tenant::factory()->create();

        // The customer surface resolves the tenant from the authenticated
        // user's claim (InitializeCurrentTenant), not from X-Tenant-ID — the
        // buyer must belong to the tenant the cart lives in.
        $this->user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    }

    // -----------------------------------------------------------------
    // Checkout requires Idempotency-Key header
    // -----------------------------------------------------------------

    public function test_checkout_requires_idempotency_key_header(): void
    {
        $this->actingAs($this->user, 'user-api');

        $response = $this->postJson('/api/user/v1/checkout', [
            'shipping_method_id' => 1,
            'shipping_address' => [
                'first_name' => 'John',
                'last_name' => 'Doe',
                'phone' => '201012345678',
                'address_line_1' => '123 Main St',
                'city' => 'Cairo',
                'country' => 'EG',
            ],
        ], [
            'X-Tenant-ID' => $this->tenant->id,
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath(
            'errors.idempotency_key',
            [__('invoice::app.checkout.idempotency-key-required')],
        );
    }

    /**
     * BE-1: the header lands in invoices.idempotency_key (varchar 255). An
     * overlong key used to pass the presence check and die on insert with a
     * 500; it must be rejected with the project's 422 envelope instead.
     */
    public function test_checkout_rejects_an_idempotency_key_longer_than_255_characters(): void
    {
        $this->actingAs($this->user, 'user-api');

        $response = $this->postJson('/api/user/v1/checkout', [
            'shipping_method_id' => 1,
            'shipping_address' => [
                'first_name' => 'John',
                'last_name' => 'Doe',
                'phone' => '201012345678',
                'address_line_1' => '123 Main St',
                'city' => 'Cairo',
                'country' => 'EG',
            ],
        ], [
            'X-Tenant-ID' => $this->tenant->id,
            'Idempotency-Key' => str_repeat('k', 300),
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('success', false);
        $response->assertJsonPath('statusCode', 422);
        $response->assertJsonPath(
            'errors.idempotency_key',
            [__('invoice::app.checkout.idempotency-key-too-long')],
        );
        $this->assertDatabaseMissing('invoices', ['idempotency_key' => str_repeat('k', 300)]);
    }

    public function test_checkout_returns_a_field_error_for_a_non_text_shipping_phone(): void
    {
        $this->actingAs($this->user, 'user-api');
        $payload = $this->checkoutPayload();
        $payload['shipping_address']['phone'] = ['not a number'];
        $this->postJson('/api/user/v1/checkout', $payload, ['Idempotency-Key' => 'bad-phone-type', 'X-Tenant-ID' => $this->tenant->id])
            ->assertUnprocessable()->assertJsonPath('success', false)->assertJsonValidationErrors('shipping_address.phone');
    }

    public function test_checkout_localizes_an_invalid_shipping_phone(): void
    {
        $this->actingAs($this->user, 'user-api');
        $payload = $this->checkoutPayload();
        $payload['shipping_address']['phone'] = 'invalid';
        $response = $this->postJson('/api/user/v1/checkout', $payload, [
            'Accept-Language' => 'ar',
            'Idempotency-Key' => 'bad-phone-ar',
            'X-Tenant-ID' => $this->tenant->id,
        ])->assertUnprocessable();

        $this->assertSame('أدخل رقم هاتف صحيحًا مع رمز الدولة.', $response->json('errors')['shipping_address.phone'][0]);
    }

    public function test_checkout_rejects_overlong_payment_method(): void
    {
        $this->actingAs($this->user, 'user-api');

        $response = $this->postJson('/api/user/v1/checkout', array_merge($this->checkoutPayload(), [
            'payment_method' => str_repeat('x', 51),
        ]), [
            'X-Tenant-ID' => $this->tenant->id,
            'Idempotency-Key' => 'idem-ctl-pm-too-long',
        ]);

        $response->assertStatus(422);
        $response->assertJsonStructure(['errors' => ['payment_method'], 'message', 'statusCode']);
    }

    // -----------------------------------------------------------------
    // Checkout response shape: 201 on create, 200 on replay,
    // data = {invoice, payment}
    // -----------------------------------------------------------------

    public function test_checkout_returns_201_then_replays_after_cart_expires_and_new_purchases_pause(): void
    {
        $cart = $this->seedCart();
        $this->bindInventoryMock();
        $this->actingAs($this->user, 'user-api');
        $payload = $this->review($this->checkoutPayload(['payment_method' => 'cod']), ['X-Tenant-ID' => $this->tenant->id, 'Idempotency-Key' => 'start']);
        $offerPolicy = app(EntitlementServiceInterface::class);
        $entitlements = $this->mock(EntitlementServiceInterface::class);
        $entitlements->shouldReceive('scopeVendorOffers')->andReturnUsing($offerPolicy->scopeVendorOffers(...));
        $entitlements->shouldReceive('canStartSales')->with((int) $this->tenant->id)->once()->andReturnTrue();
        $entitlements->shouldReceive('orderPeriodForPlacement')->with((int) $this->tenant->id, 1)->once()->andReturnNull();

        $initiator = $this->createMock(PaymentInitiatorInterface::class);
        $initiator->expects($this->once())
            ->method('initiate')
            ->with($this->isInstanceOf(Invoice::class), 'cod')
            ->willReturn(new PaymentInitiationResult('awaiting_confirmation', null, 'proof_required'));
        $this->app->instance(PaymentInitiatorInterface::class, $initiator);

        $headers = [
            'X-Tenant-ID' => $this->tenant->id,
            'Idempotency-Key' => 'idem-ctl-201-then-200',
        ];

        $first = $this->actingAs($this->user, 'user-api')
            ->postJson('/api/user/v1/checkout', $payload, $headers);

        $first->assertStatus(201);
        $first->assertJsonPath('success', true);
        $first->assertJsonPath('statusCode', 201);
        $first->assertJsonPath('data.payment.status', 'awaiting_confirmation');
        $first->assertJsonPath('data.payment.gateway_reference', 'proof_required');
        $first->assertJsonPath('data.payment.redirect_url', null);
        $first->assertJsonStructure([
            'data' => [
                'invoice' => ['id', 'invoice_number', 'grand_total', 'status', 'orders'],
                'payment' => ['status', 'redirect_url', 'gateway_reference'],
            ],
        ]);

        $invoiceId = (int) $first->json('data.invoice.id');
        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'idempotency_key' => 'idem-ctl-201-then-200']);

        $cart->refresh()->forceFill(['expires_at' => now()->subDay()])->save();
        app(StorefrontSettingsServiceInterface::class)->update(['maintenance_mode' => true], $this->tenant->id);

        // Same key → replay: 200, same invoice, gateway NOT called again.
        $replay = $this->actingAs($this->user, 'user-api')
            ->postJson('/api/user/v1/checkout', $payload, $headers);

        $replay->assertStatus(200);
        $replay->assertJsonPath('statusCode', 200);
        $replay->assertJsonPath('data.invoice.id', $invoiceId);
        $this->assertSame(1, Invoice::where('idempotency_key', 'idem-ctl-201-then-200')->count());

        $this->postJson('/api/user/v1/checkout', $payload, [
            ...$headers, 'Idempotency-Key' => 'maintenance-new-checkout',
        ])->assertOk()->assertJsonPath('data.invoice.id', $invoiceId);
        $this->getJson('/api/user/v1/invoices/'.$invoiceId, $headers)->assertOk();
        $this->assertDatabaseMissing('invoices', ['idempotency_key' => 'maintenance-new-checkout']);
    }

    public function test_paused_store_returns_a_machine_readable_denial_for_a_new_checkout(): void
    {
        $this->seedCart();
        $this->actingAs($this->user, 'user-api');
        $payload = $this->review($this->checkoutPayload(), ['X-Tenant-ID' => $this->tenant->id, 'Idempotency-Key' => 'paused']);
        $this->mock(EntitlementServiceInterface::class)
            ->shouldReceive('canStartSales')->with((int) $this->tenant->id)->once()->andReturnFalse();

        $this->actingAs($this->user, 'user-api')
            ->postJson('/api/user/v1/checkout', $payload, [
                'X-Tenant-ID' => $this->tenant->id,
                'Idempotency-Key' => 'paused-new-checkout',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.code', 'new_purchases_unavailable');

        $this->assertDatabaseMissing('invoices', ['idempotency_key' => 'paused-new-checkout']);
    }

    public function test_checkout_returns_503_when_payment_port_is_unbound(): void
    {
        $this->seedCart();
        $this->bindInventoryMock();
        $this->actingAs($this->user, 'user-api');
        $payload = $this->review($this->checkoutPayload(), ['X-Tenant-ID' => $this->tenant->id, 'Idempotency-Key' => 'no-payment']);
        unset($this->app[PaymentInitiatorInterface::class]);

        $response = $this->actingAs($this->user, 'user-api')
            ->postJson('/api/user/v1/checkout', $payload, [
                'X-Tenant-ID' => $this->tenant->id,
                'Idempotency-Key' => 'idem-ctl-503',
            ]);

        $response->assertStatus(503);
        $response->assertJsonPath('success', false);
        $response->assertJsonStructure(['errors' => ['payment', 'invoice_id']]);

        // Invoice + order persist even though no payment was started.
        $this->assertDatabaseHas('invoices', ['idempotency_key' => 'idem-ctl-503']);
        $this->assertDatabaseHas('orders', [
            'tenant_id' => $this->tenant->id,
            'user_id' => $this->user->id,
            'idempotency_key' => 'idem-ctl-503',
        ]);
    }

    public function test_checkout_returns_422_with_invoice_id_when_gateway_initiation_fails(): void
    {
        $this->seedCart();
        $this->bindInventoryMock();

        $initiator = $this->createMock(PaymentInitiatorInterface::class);
        $initiator->expects($this->once())->method('initiate')
            ->willThrowException(new \RuntimeException('Unknown payment provider [foo].'));
        $this->app->instance(PaymentInitiatorInterface::class, $initiator);

        $this->actingAs($this->user, 'user-api');
        $payload = $this->review($this->checkoutPayload(['payment_method' => 'foo']), ['X-Tenant-ID' => $this->tenant->id, 'Idempotency-Key' => 'gateway']);
        $response = $this->postJson('/api/user/v1/checkout', $payload, [
            'X-Tenant-ID' => $this->tenant->id,
            'Idempotency-Key' => 'idem-ctl-gateway-fail',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('success', false);
        $response->assertJsonPath('message', __('invoice::app.checkout.payment-failed'));
        $response->assertJsonPath('errors.payment', __('invoice::app.checkout.payment-failed'));

        $invoice = Invoice::where('idempotency_key', 'idem-ctl-gateway-fail')->firstOrFail();
        $response->assertJsonPath('errors.invoice_id', (int) $invoice->id);
        $this->postJson('/api/user/v1/checkout', $payload, ['X-Tenant-ID' => $this->tenant->id, 'Idempotency-Key' => 'idem-ctl-gateway-fail'])
            ->assertOk()->assertJsonPath('data.invoice.id', $invoice->id);
        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_checkout_returns_422_for_expired_cart(): void
    {
        $cart = $this->seedCart();
        $this->actingAs($this->user, 'user-api');
        $payload = $this->review($this->checkoutPayload(), ['X-Tenant-ID' => $this->tenant->id, 'Idempotency-Key' => 'expiring']);
        $cart->forceFill(['expires_at' => now()->subDay()])->save();
        $this->bindInventoryMock();

        $response = $this->actingAs($this->user, 'user-api')
            ->postJson('/api/user/v1/checkout', $payload, [
                'X-Tenant-ID' => $this->tenant->id,
                'Idempotency-Key' => 'idem-ctl-expired',
            ]);

        $response->assertStatus(422);
        $response->assertJsonPath('message', 'Cart has expired.');
        $this->assertDatabaseMissing('invoices', ['idempotency_key' => 'idem-ctl-expired']);
    }

    // -----------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------

    public function test_guest_cod_checkout_creates_owned_invoice_and_replays_without_duplicate_order(): void
    {
        $token = $this->postJson('/api/user/v1/guest/session', [], ['X-Tenant-ID' => $this->tenant->id])->assertCreated()->json('data.token');
        $this->user = GuestShoppingSession::query()->firstOrFail()->user;
        $this->seedCart();
        $this->bindInventoryMock();
        $initiator = $this->createMock(PaymentInitiatorInterface::class);
        $initiator->expects($this->once())->method('initiate')->with($this->isInstanceOf(Invoice::class), 'cod')->willReturn(new PaymentInitiationResult('pending'));
        $this->app->instance(PaymentInitiatorInterface::class, $initiator);
        $headers = ['X-Tenant-ID' => $this->tenant->id, 'X-Guest-Token' => $token, 'Idempotency-Key' => 'guest-success'];
        $payload = $this->review($this->checkoutPayload(['payment_method' => 'cod']), $headers);
        $first = $this->postJson('/api/user/v1/guest/checkout', $payload, $headers)->assertCreated();
        $invoiceId = $first->json('data.invoice.id');
        $this->assertDatabaseHas('orders', ['user_id' => $this->user->id, 'is_guest_checkout' => 1]);
        app(StorefrontSettingsServiceInterface::class)->update(['maintenance_mode' => true, 'guest_checkout_enabled' => false], $this->tenant->id);

        $this->postJson('/api/user/v1/guest/checkout', $payload, $headers)->assertOk()->assertJsonPath('data.invoice.id', $invoiceId);
        $this->getJson('/api/user/v1/guest/invoices/'.$invoiceId, $headers)->assertOk();
        $this->postJson('/api/user/v1/guest/checkout', $payload, [...$headers, 'Idempotency-Key' => 'guest-paused'])
            ->assertOk()->assertJsonPath('data.invoice.id', $invoiceId);
        $this->getJson('/api/user/v1/guest/checkout/recover', $headers)->assertOk()->assertJsonPath('data.checkouts.0.invoice_id', $invoiceId);
        $this->postJson('/api/user/v1/guest/session', [], ['X-Tenant-ID' => $this->tenant->id])
            ->assertServiceUnavailable()->assertJsonPath('errors.code', 'storefront_maintenance');
        $this->assertDatabaseMissing('invoices', ['idempotency_key' => 'guest-paused']);
        $this->assertDatabaseCount('guest_shopping_sessions', 1);
        $this->assertSame(1, Invoice::where('idempotency_key', 'guest-success')->count());
    }

    public function test_conflicting_replay_and_late_requests_never_consume_the_refilled_basket(): void
    {
        $cart = $this->seedCart();
        $this->bindInventoryMock();
        $this->actingAs($this->user, 'user-api');
        $this->mock(PaymentInitiatorInterface::class)->shouldReceive('initiate')->twice()->andReturn(new PaymentInitiationResult('pending'));
        $headers = ['X-Tenant-ID' => $this->tenant->id, 'Idempotency-Key' => 'first'];
        $url = '/api/user/v1/checkout';
        $item = $cart->items()->firstOrFail();
        $data = $this->checkoutPayload(['payment_method' => 'cod']);
        $this->postJson($url, $data, $headers)->assertConflict()->assertJsonPath('errors.code', 'checkout_refresh_required');
        $a = $this->review($data, $headers);
        $first = $this->postJson($url, $a, $headers)->assertCreated()->json('data.invoice');
        $item->replicate()->save();
        $this->postJson($url, [...$a, 'notes' => 'new delivery'], $headers)
            ->assertConflict()->assertJsonPath('errors.code', 'idempotency_conflict');
        $this->postJson($url, array_reverse($a, true), $headers)->assertOk()->assertJsonPath('data.invoice.id', $first['id']);
        $other = [...$headers, 'Idempotency-Key' => 'other'];
        $this->postJson($url, $a, $other)->assertOk()->assertJsonPath('data.invoice.id', $first['id']);
        $this->postJson($url.'/start', array_intersect_key($a, array_flip(['purchase_cycle', 'basket_version'])), $other)
            ->assertOk()->assertJsonPath('data.invoice_id', $first['id']);
        $this->assertSame(1, $cart->items()->count());
        $bHeaders = [...$headers, 'Idempotency-Key' => 'second'];
        $b = $this->review($data, $bHeaders);
        $this->assertNotSame($a['purchase_cycle'], $b['purchase_cycle']);
        $this->postJson($url, $b, $headers)->assertConflict();
        $second = $this->postJson($url, $b, $bHeaders)->assertCreated()->json('data.invoice');
        $this->assertNotSame($first['id'], $second['id']);
        $this->postJson($url, $a, $headers)->assertOk()->assertJsonPath('data.invoice.orders.0.id', $first['orders'][0]['id']);
        $this->getJson($url.'/recover', $headers)->assertOk()->assertJsonCount(2, 'data.checkouts')
            ->assertJsonMissingPath('data.checkouts.0.shipping_address');
        $this->assertDatabaseCount('invoices', 2);
        $this->assertDatabaseCount('orders', 2);
        $this->assertDatabaseCount('checkout_sessions', 2);
    }

    public function test_a_claimed_invoice_cannot_be_rebound_to_a_previously_rejected_checkout(): void
    {
        $cart = $this->seedCart();
        $this->actingAs($this->user, 'user-api');
        $headers = ['X-Tenant-ID' => $this->tenant->id, 'Idempotency-Key' => 'claimed-between-attempts'];
        $input = $this->review($this->checkoutPayload(), $headers);
        $url = '/api/user/v1/checkout';
        $input['quote_revision'] = str_repeat('0', 64);
        $this->postJson($url, $input, $headers)->assertUnprocessable();
        $this->assertDatabaseCount('invoices', 0);
        // A guest purchase with the same key is now owned by this customer.
        $claimed = Invoice::create([
            'tenant_id' => $this->tenant->id, 'user_id' => $this->user->id, 'currency_id' => $cart->currency_id,
            'invoice_number' => 'CLAIMED', 'subtotal' => '20.00', 'grand_total' => '20.00',
            'idempotency_key' => $headers['Idempotency-Key'],
        ]);
        $this->postJson($url, $input, $headers)->assertConflict()->assertJsonPath('errors.code', 'idempotency_conflict');
        $this->assertNull($claimed->fresh()->checkout_session_id);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('checkout_payment_operations', 0);
        $this->assertSame(1, $cart->items()->count());
    }

    public function test_expiry_is_independent_of_cart_and_restart_cannot_revive_an_old_confirmation(): void
    {
        $cart = $this->seedCart();
        $this->actingAs($this->user, 'user-api');
        $headers = ['X-Tenant-ID' => $this->tenant->id, 'Idempotency-Key' => 'expiry'];
        $input = $this->review($this->checkoutPayload(), $headers);
        $url = '/api/user/v1/checkout';
        $this->travel(29)->minutes();
        $this->getJson($url.'/'.$input['checkout_id'], $headers)->assertOk()->assertJsonPath('data.status', 'open');
        $this->travel(2)->minutes();
        $this->getJson($url.'/recover', $headers)->assertOk()->assertJsonPath('data.checkouts.0.status', 'expired');
        $this->postJson($url, $input, $headers)->assertConflict()->assertJsonPath('errors.code', 'checkout_expired');
        $restart = ['purchase_cycle' => $input['purchase_cycle'], 'basket_version' => $input['basket_version'], 'restart' => true];
        $fresh = [...$headers, 'Idempotency-Key' => 'restart'];
        $cycle = $this->postJson($url.'/start', $restart, $fresh)->assertOk()->json('data.purchase_cycle');
        $this->assertNotSame($input['purchase_cycle'], $cycle);
        $this->postJson($url.'/start', $restart, $fresh)->assertOk()->assertJsonPath('data.purchase_cycle', $cycle);
        $this->postJson($url, $input, $headers)->assertConflict();
        $this->assertSame(1, $cart->items()->count());
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_unreviewed_changes_and_wrong_owner_cannot_place_or_read_checkout(): void
    {
        $cart = $this->seedCart();
        $this->actingAs($this->user, 'user-api');
        $headers = ['X-Tenant-ID' => $this->tenant->id, 'Idempotency-Key' => 'changed'];
        $input = $this->review($this->checkoutPayload(), $headers);
        $url = '/api/user/v1/checkout';
        $this->postJson($url, [...$input, 'quote_revision' => str_repeat('0', 64)], $headers)
            ->assertUnprocessable()->assertJsonStructure(['errors' => ['quote_revision']]);
        $this->postJson($url, $input, $headers)->assertConflict()->assertJsonPath('errors.code', 'idempotency_conflict');
        $this->postJson($url, [...$input, 'tender_revision' => str_repeat('0', 64)], [...$headers, 'Idempotency-Key' => 'credit'])->assertConflict();
        $item = $cart->items()->firstOrFail();
        $this->putJson('/api/user/v1/cart/items/'.$item->id, ['quantity' => 1], $headers)->assertSuccessful();
        $this->postJson($url, $input, [...$headers, 'Idempotency-Key' => 'other'])->assertConflict();
        $this->actingAs(User::factory()->create(['tenant_id' => $this->tenant->id]), 'user-api');
        $this->getJson($url.'/'.$input['checkout_id'], $headers)->assertNotFound();
        $this->postJson($url, $input, $headers)->assertNotFound();
        $this->getJson($url.'/recover', $headers)->assertOk()->assertJsonCount(0, 'data.checkouts');
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(1, $cart->items()->sole()->quantity);
    }

    public function test_guest_purchase_access_does_not_follow_a_replacement_or_expired_token(): void
    {
        $headers = ['X-Tenant-ID' => $this->tenant->id, 'Idempotency-Key' => 'private'];
        $base = '/api/user/v1/guest/';
        $token = $this->postJson($base.'session', [], $headers)->assertCreated()->json('data.token');
        $session = GuestShoppingSession::query()->sole();
        $this->user = $session->user;
        $this->seedCart();
        $original = $headers + ['X-Guest-Token' => $token];
        $input = $this->review($this->checkoutPayload(['payment_method' => 'cod']), $original);
        $other = $headers + ['X-Guest-Token' => $this->postJson($base.'session', [], $headers)->assertCreated()->json('data.token')];
        $this->getJson($base.'checkout/recover', $other)->assertOk()->assertJsonCount(0, 'data.checkouts');
        $this->getJson($base.'checkout/'.$input['checkout_id'], $other)->assertNotFound();
        $this->postJson($base.'checkout', $input, $other)->assertNotFound();
        $this->getJson($base.'checkout/recover', [...$original, 'X-Tenant-ID' => Tenant::factory()->create()->id])->assertNotFound();
        $session->update(['expires_at' => now()->subSecond()]);
        $this->getJson($base.'checkout/recover', $original)->assertNotFound();
        $this->postJson($base.'checkout', $input, $original)->assertNotFound();
        $this->assertDatabaseCount('orders', 0);
    }

    private function review(array $data, array $headers): array
    {
        $url = '/api/user/v1/'.(isset($headers['X-Guest-Token']) ? 'guest/' : '');
        $quote = $this->postJson($url.'cart/shipping-estimate', ['address' => ['country' => 'EG', 'region' => 'Cairo']], $headers)
            ->assertOk()->json('data.0.quote');
        $basket = ['purchase_cycle' => $quote['purchase_cycle'], 'basket_version' => $quote['basket_version']];
        $id = $this->postJson($url.'checkout/start', $basket, $headers)->assertOk()->json('data.checkout_id');
        $this->postJson($url.'checkout/start', $basket, $headers)->assertOk()->assertJsonPath('data.checkout_id', $id);

        return $data + $basket + ['checkout_id' => $id, 'quote_revision' => $quote['revision'], 'tender_revision' => $quote['tender_revision'],
            'quoted_external_payment_due' => $quote['external_payment_due'], 'wallet_hold_public_id' => null];
    }

    protected function seedCart(): Cart
    {
        $product = Product::factory()->create([
            'tenant_id' => $this->tenant->id,
            'status' => ProductStatus::ACTIVE,
        ]);

        $variant = ProductVariant::factory()->create([
            'product_id' => $product->id,
            'tenant_id' => $this->tenant->id,
            'is_active' => true,
        ]);

        $variant->update(['price' => '10.00']);
        $cart = Cart::create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $this->user->id,
            'currency_id' => 1,
            'subtotal' => '20.00',
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'grand_total' => '20.00',
            'expires_at' => now()->addDays(7),
        ]);

        CartItem::create([
            'cart_id' => $cart->id,
            'tenant_id' => $this->tenant->id,
            'variant_id' => $variant->id,
            'quantity' => 2,
            'unit_price' => '10.00',
            'line_total' => '20.00',
        ]);

        return $cart;
    }

    protected function bindInventoryMock(): void
    {
        $inventory = $this->createMock(InventoryServiceInterface::class);
        $inventory->method('getBalance')->willReturn(null);
        $inventory->method('reserve')->willReturn(new InventoryReservation);
        $this->app->instance(InventoryServiceInterface::class, $inventory);
    }

    protected function checkoutPayload(array $overrides = []): array
    {
        return array_merge([
            'shipping_method_id' => 1,
            'shipping_address' => [
                'first_name' => 'John',
                'last_name' => 'Doe',
                'phone' => '+1234567890',
                'address_line_1' => '123 Main St',
                'city' => 'Cairo',
                'state' => 'Cairo',
                'country' => 'EG',
                'postal_code' => '12345',
            ],
        ], $overrides);
    }
}
