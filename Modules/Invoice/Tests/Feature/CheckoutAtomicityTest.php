<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Modules\Cart\App\Contracts\CartServiceInterface;
use Modules\Coupon\App\Models\Coupon;
use Modules\GiftCard\App\Services\GiftCardValidationService;
use Modules\GiftCard\Tests\CreatesGiftCardFixtures;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Exceptions\InsufficientStockException;
use Modules\Invoice\App\Contracts\CheckoutServiceInterface;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\Tests\Feature\Concerns\BuildsMultiVendorCheckoutFixtures;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderAddress;
use Modules\Order\App\Models\OrderItem;
use Modules\Vendor\App\Models\Vendor;
use Modules\Wallet\App\Enums\WalletAccountStatus;
use Modules\Wallet\App\Enums\WalletHoldStatus;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Models\WalletHold;
use Modules\Wallet\App\Support\SourceEventKeyBuilder;
use Tests\TestCase;

/**
 * 079-multi-vendor-checkout, REQ-079-002: every `Order` produced by one
 * checkout is created atomically with its parent `Invoice` — "a simulated
 * failure partway through multi-order creation leaves zero orders and zero
 * invoices for that checkout attempt".
 *
 * The failure is deliberately targeted at the **second** vendor group. By
 * that point the first group's order, its items and its address snapshots
 * already exist inside the still-open transaction, so this proves the whole
 * checkout rolls back — not merely that creation never started.
 */
class CheckoutAtomicityTest extends TestCase
{
    use BuildsMultiVendorCheckoutFixtures;
    use CreatesGiftCardFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCheckoutFixtures();
    }

    public function test_a_vetoed_address_insert_aborts_checkout_before_cart_consumption(): void
    {
        $cart = $this->createCart();
        $this->addCartItem($cart, $this->createActiveVariant(), 1, '50.00');
        $this->bindInventoryDouble();
        OrderAddress::creating(static fn () => false);
        try {
            $this->runCheckout('veto-address');
            self::fail('A missing shipping snapshot must abort placement.');
        } catch (\RuntimeException $failure) {
            self::assertStringContainsString('OrderAddress', $failure->getMessage());
        }
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertDatabaseCount('invoices', 0);
        self::assertSame(1, $cart->items()->count());
    }

    public function test_rollback_at_consumption_then_retry_and_replay_have_one_set_of_financial_effects(): void
    {
        Notification::fake();
        $cart = $this->createCart();
        foreach ([1, 2] as $index) {
            $variant = $this->createActiveVariant(Vendor::factory()->create()->id);
            $this->addCartItem($cart, $variant, 1, '50.00');
            app(InventoryServiceInterface::class)->initBalance($variant, tenantId: $this->tenantId)->update(['on_hand' => 5]);
        }
        $coupon = Coupon::create(['tenant_id' => $this->tenantId, 'code' => 'SAVE10', 'type' => 'fixed', 'value' => '10.00', 'is_active' => 1, 'is_stackable' => 1]);
        $cart->update(['coupon_id' => $coupon->id, 'coupon_code' => 'SAVE10']);
        $card = $this->giftCardFixture('50.00', ['tenant_id' => $this->tenantId, 'owner_user_id' => $this->userId, 'currency_id' => $cart->currency_id]);
        app(CartServiceInterface::class)->applyOwnedGiftCard($cart, $card->public_id, '20.00');
        $account = WalletAccount::create([
            'public_id' => (string) Str::uuid(), 'tenant_id' => $this->tenantId, 'user_id' => $this->userId,
            'currency_id' => $cart->currency_id, 'balance' => '100.00', 'held_balance' => '10.00',
            'status' => WalletAccountStatus::ACTIVE->value, 'lock_version' => 0, 'last_activity_at' => now(),
        ]);
        $hold = WalletHold::create([
            'public_id' => (string) Str::uuid(), 'tenant_id' => $this->tenantId, 'wallet_account_id' => $account->id,
            'currency_id' => $cart->currency_id, 'amount' => '10.00', 'status' => WalletHoldStatus::ACTIVE->value,
            'idempotency_key' => 'cart-hold', 'source_event_key' => SourceEventKeyBuilder::holdReserve($this->tenantId, $cart->id, 'hold'),
            'payload_hash' => SourceEventKeyBuilder::payloadHash('fixture'), 'cart_id' => $cart->id,
            'payment_attempt_key' => 'hold', 'expires_at' => now()->addMinutes(30),
        ]);
        $data = [...$this->validCheckoutData(), ...$this->quotedFields($cart->refresh()), 'wallet_hold_public_id' => $hold->public_id, 'payment_method' => 'cod'];
        $this->assertSame('60.00', $data['quoted_external_payment_due']);
        $submit = fn () => app(CheckoutServiceInterface::class)->checkout($this->userId, $this->tenantId, 'funded', $data);
        $fault = true;
        DB::listen(static function ($query) use (&$fault): void {
            if ($fault && str_starts_with(strtolower($query->sql), 'delete from') && str_contains($query->sql, 'cart_items')) {
                $fault = false;
                throw new \RuntimeException('injected cart reset failure');
            }
        });
        try {
            $submit();
            self::fail('The fault must roll back even the last step of placement');
        } catch (\RuntimeException $e) {
            self::assertSame('injected cart reset failure', $e->getMessage());
        }
        foreach (['orders', 'invoices', 'coupon_redemptions', 'gift_card_reservations', 'order_wallet_payments',
            'inventory_reservations', 'checkout_payment_operations', 'notification_deliveries'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        self::assertSame(0, (int) $coupon->fresh()->used_count);
        self::assertSame(WalletHoldStatus::ACTIVE, $hold->fresh()->status);
        self::assertSame(0, (int) DB::table('inventory_balances')->sum('reserved'));
        self::assertSame(2, $cart->items()->count());
        Notification::assertNothingSent();
        $first = $submit();
        $notifications = DB::table('notification_deliveries')->count();
        $replay = $submit();
        self::assertFalse($replay->created);
        self::assertSame($first->invoice->id, $replay->invoice->id);
        self::assertSame($first->invoice->orders->modelKeys(), $replay->invoice->orders->modelKeys());
        self::assertSame(1, (int) $coupon->fresh()->used_count);
        $this->assertDatabaseCount('coupon_redemptions', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('payments', ['invoice_id' => $first->invoice->id, 'amount' => '60.00']);
        $this->assertDatabaseCount('gift_card_reservations', 2);
        self::assertSame('50.00', $card->fresh()->current_balance);
        self::assertSame('30.00', app(GiftCardValidationService::class)->available($card->fresh()));
        self::assertSame(WalletHoldStatus::SPLIT, $hold->fresh()->status);
        self::assertSame('100.00', $account->fresh()->balance);
        self::assertSame('10.00', $account->fresh()->held_balance);
        $this->assertDatabaseCount('wallet_holds', 3);
        $this->assertDatabaseCount('order_wallet_payments', 2);
        $this->assertDatabaseCount('inventory_reservations', 2);
        self::assertSame(2, (int) DB::table('inventory_balances')->sum('reserved'));
        $this->assertDatabaseCount('notification_deliveries', $notifications);
    }

    public function test_reservation_failure_on_the_second_vendor_group_rolls_back_every_order_and_the_invoice(): void
    {
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();

        $variantA = $this->createActiveVariant((int) $vendorA->id);
        $variantB = $this->createActiveVariant((int) $vendorB->id);

        // Insertion order fixes the grouping order: A is reserved first, B
        // second, so the failure lands after A's order already exists.
        $cart = $this->createCart();
        $this->addCartItem($cart, $variantA, 1, '10.00');
        $this->addCartItem($cart, $variantB, 1, '20.00');

        $this->bindInventoryDouble(failOnVariantId: (int) $variantB->id);

        $this->expectException(InsufficientStockException::class);

        try {
            $this->runCheckout('idem-079-atomicity');
        } finally {
            // Nothing from either vendor group survives.
            $this->assertSame(0, Order::where('tenant_id', $this->tenantId)->count());
            $this->assertSame(0, OrderItem::where('tenant_id', $this->tenantId)->count());
            $this->assertSame(0, OrderAddress::where('tenant_id', $this->tenantId)->count());
            $this->assertSame(0, Invoice::where('tenant_id', $this->tenantId)->count());

            // Specifically: the FIRST group's order — created before the
            // failure — must be gone too.
            $this->assertSame(
                0,
                OrderItem::where('tenant_id', $this->tenantId)
                    ->where('vendor_id', $vendorA->id)
                    ->count(),
                "The first vendor group's order must be rolled back along with the failed one.",
            );
        }
    }

    /**
     * The same guarantee when the very first group fails — no invoice is
     * ever left behind without its orders.
     */
    public function test_reservation_failure_on_the_first_vendor_group_leaves_nothing_behind(): void
    {
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();

        $variantA = $this->createActiveVariant((int) $vendorA->id);
        $variantB = $this->createActiveVariant((int) $vendorB->id);

        $cart = $this->createCart();
        $this->addCartItem($cart, $variantA, 1, '10.00');
        $this->addCartItem($cart, $variantB, 1, '20.00');

        $this->bindInventoryDouble(failOnVariantId: (int) $variantA->id);

        $this->expectException(InsufficientStockException::class);

        try {
            $this->runCheckout('idem-079-atomicity-first');
        } finally {
            $this->assertSame(0, Order::where('tenant_id', $this->tenantId)->count());
            $this->assertSame(0, Invoice::where('tenant_id', $this->tenantId)->count());
        }
    }

    /**
     * A rolled-back attempt must not burn its idempotency key: the buyer can
     * retry the same checkout once stock is available and get a real
     * invoice, rather than a replay of a checkout that never happened.
     */
    public function test_a_rolled_back_attempt_can_be_retried_with_the_same_idempotency_key(): void
    {
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();

        $variantA = $this->createActiveVariant((int) $vendorA->id);
        $variantB = $this->createActiveVariant((int) $vendorB->id);

        $cart = $this->createCart();
        $this->addCartItem($cart, $variantA, 1, '10.00');
        $this->addCartItem($cart, $variantB, 1, '20.00');

        $this->bindInventoryDouble(failOnVariantId: (int) $variantB->id);

        try {
            $this->runCheckout('idem-079-retry');
            $this->fail('Expected the first attempt to fail on the second vendor group.');
        } catch (InsufficientStockException) {
            // expected
        }

        $this->assertSame(0, Invoice::where('tenant_id', $this->tenantId)->count());

        $this->assertDatabaseCount('checkout_sessions', 1);
        $this->assertDatabaseHas('checkout_sessions', ['confirmed_at' => null, 'confirmation_hash' => null]);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('checkout_payment_operations', 0);
        $this->assertDatabaseCount('cart_items', 2);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertDatabaseCount('order_addresses', 0);

        // Stock is back — the retry succeeds and produces the full split.
        $this->bindInventoryDouble();

        $invoice = $this->checkoutInvoice('idem-079-retry');

        $this->assertCount(2, $invoice->orders);
        $this->assertSame(1, Invoice::where('tenant_id', $this->tenantId)->count());
        $this->assertSame(
            $this->sumGrandTotals($invoice->orders),
            (string) $invoice->grand_total,
        );

        // Losing the response to a successful retry must not split the cart twice.
        $replay = $this->runCheckout('idem-079-retry');

        $this->assertFalse($replay->created);
        $this->assertDatabaseCount('checkout_sessions', 1);
        $this->assertDatabaseCount('checkout_payment_operations', 1);
        $this->assertDatabaseCount('cart_items', 0);
        $this->assertDatabaseCount('payments', 1);
        $this->assertTrue($replay->invoice->is($invoice));
        $this->assertEqualsCanonicalizing($invoice->orders->modelKeys(), $replay->invoice->orders->modelKeys());
        $this->assertSame(2, Order::where('tenant_id', $this->tenantId)->count());
        $this->assertSame(1, Invoice::where('tenant_id', $this->tenantId)->count());
    }
}
