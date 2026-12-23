<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Cart\App\Contracts\CartQuoteInterface;
use Modules\Cart\App\Contracts\CartServiceInterface;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\GuestShoppingSession;
use Modules\Coupon\App\Models\Coupon;
use Modules\Currency\App\Models\Currency;
use Modules\FlashSale\App\Contracts\FlashSaleAllocationInterface;
use Modules\FlashSale\App\Enums\FlashSaleAllocationStatus;
use Modules\FlashSale\App\Enums\FlashSaleStatus;
use Modules\FlashSale\App\Jobs\ExpireFlashSaleAllocationsJob;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleProduct;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Enums\InventoryReservationStatus;
use Modules\Inventory\App\Models\InventoryReservation;
use Modules\Inventory\App\Services\InventoryService;
use Modules\Invoice\App\Contracts\CheckoutServiceInterface;
use Modules\Invoice\App\Contracts\PaymentInitiatorInterface;
use Modules\Invoice\App\DTOs\PaymentInitiationResult;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Exceptions\CheckoutValidationException;
use Modules\Invoice\Tests\Feature\Concerns\BuildsMultiVendorCheckoutFixtures;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Enums\PaymentIntentStatus;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\PaymentIntent;
use Modules\Payment\Database\Factories\PaymentGatewayFactory;
use Modules\Settings\App\Models\FeatureRelease;
use Modules\Settings\App\Support\FlashSaleRelease;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

final class FlashSaleCheckoutAllocationTest extends TestCase
{
    use BuildsMultiVendorCheckoutFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Currency::factory()->usd()->create(['id' => 1]);
        $this->setUpCheckoutFixtures();
        $this->bindInventoryDouble();
    }

    public function test_checkout_reserves_the_entire_discounted_line_then_captures_once(): void
    {
        [$cart, $offer] = $this->campaignCart();
        $invoice = $this->checkoutInvoice('flash-checkout');
        $order = $invoice->orders()->sole();
        $line = $order->items()->sole();

        self::assertSame('80.00', (string) $invoice->grand_total);
        self::assertSame($offer->id, (int) $line->flash_sale_product_id);
        $this->assertDatabaseHas('flash_sale_allocations', [
            'tenant_id' => $this->tenantId, 'order_item_id' => $line->id, 'quantity' => 1,
            'discount_amount' => '20.00', 'status' => FlashSaleAllocationStatus::COD_ACCEPTED->value,
        ]);
        $allocations = app(FlashSaleAllocationInterface::class);
        self::assertSame([$offer->id => 1], $allocations->reservedQuantities($this->tenantId, [$offer->id]));
        self::assertSame($invoice->id, $this->checkoutInvoice('flash-checkout')->id);
        self::assertSame(0, (int) $offer->fresh()->sold_count);
        self::assertSame(0, $cart->items()->count());

        $payments = app(PaymentServiceInterface::class);
        $paymentId = (int) $invoice->payments()->sole()->id;
        $payments->approveManualCapture($paymentId, 'admin', 1);
        $payments->approveManualCapture($paymentId, 'admin', 1);
        self::assertSame(1, (int) $offer->fresh()->sold_count);
        self::assertSame([], $allocations->reservedQuantities($this->tenantId, [$offer->id]));
        self::assertNotNull($line->fresh()->flash_sale_counted_at);
    }

    public function test_stale_campaign_price_requires_reconfirmation_without_creating_an_invoice(): void
    {
        [$cart, $offer] = $this->campaignCart();
        $offer->flashSale()->update(['ends_at' => now()]);

        try {
            $this->checkoutInvoice('expired-flash');
            self::fail('Checkout accepted a stale sale price.');
        } catch (CheckoutValidationException $error) {
            self::assertArrayHasKey('quote_revision', $error->errors);
            self::assertSame('100.00', $error->quote['grand_total']);
        }

        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('flash_sale_allocations', 0);
        self::assertSame(1, $cart->items()->count());

        app(CartServiceInterface::class)->recalculate($cart);
        self::assertSame('100.00', (string) $this->checkoutInvoice('expired-flash-reconfirmed')->grand_total);
    }

    public function test_release_pause_preserves_an_existing_discounted_reservation_retry_and_payment_capture(): void
    {
        [$cart, $offer] = $this->campaignCart();
        $invoice = $this->checkoutInvoice('release-pause-existing-hold');
        $order = $invoice->orders()->sole();
        $line = $order->items()->sole();
        FeatureRelease::query()->where('key', FlashSaleRelease::KEY)->sole()->update(['enabled' => false]);

        $allocations = app(FlashSaleAllocationInterface::class);
        $allocations->reserve($this->tenantId, (int) $order->id, (int) $line->id, (int) $offer->id,
            (int) $offer->variant_id, (int) $this->user->id, 1, (int) $cart->currency_id, '80.00', '20.00', now());
        $this->assertDatabaseCount('flash_sale_allocations', 1);

        app(PaymentServiceInterface::class)->approveManualCapture((int) $invoice->payments()->sole()->id, 'admin', 1);
        $this->assertDatabaseHas('flash_sale_allocations', ['order_id' => $order->id, 'status' => FlashSaleAllocationStatus::CAPTURED->value]);
        self::assertSame('80.00', (string) $invoice->fresh()->grand_total);
    }

    public function test_quantity_larger_than_remaining_uses_one_regular_price_and_no_campaign_hold(): void
    {
        [$cart] = $this->campaignCart(2);

        self::assertSame('quantity_exceeds_remaining', $cart->items()->sole()->flash_sale_offer['reason']);
        self::assertSame('200.00', (string) $this->checkoutInvoice('regular-quantity')->grand_total);
        $this->assertDatabaseCount('flash_sale_allocations', 0);
    }

    public function test_cod_order_cancellation_releases_the_capacity(): void
    {
        [, $offer] = $this->campaignCart();
        $order = $this->checkoutInvoice('cod-cancel')->orders()->sole();
        app(OrderServiceInterface::class)->updateStatus($order, OrderStatus::CANCELLED, $this->user, 'Customer cancelled');

        $this->assertDatabaseHas('flash_sale_allocations', ['order_id' => $order->id, 'status' => FlashSaleAllocationStatus::RELEASED->value]);
        self::assertSame(0, (int) $offer->fresh()->sold_count);
    }

    public function test_child_cancellation_preserves_the_remaining_discounted_cod_order_at_its_exact_due(): void
    {
        [$cart, $offer] = $this->campaignCart();
        [$vendor, $secondOffer] = $this->addVendorOffer($cart, $offer, '150.00');
        app(CartServiceInterface::class)->recalculate($cart);
        $invoice = $this->checkoutInvoice('cod-child-cancel');
        $first = $invoice->orders()->whereNull('vendor_id')->sole();
        $survives = $invoice->orders()->where('vendor_id', $vendor->id)->sole();
        $payment = $invoice->payments()->sole();
        self::assertSame('230.00', (string) $payment->amount);

        app(OrderServiceInterface::class)->updateStatus($first, OrderStatus::CANCELLED, $this->user, 'Customer cancelled one order');
        self::assertSame(PaymentStatus::FAILED, $payment->fresh()->status);
        self::assertSame('230.00', (string) $payment->fresh()->amount);
        self::assertSame(PaymentIntentStatus::CANCELLED, $payment->paymentIntent()->sole()->status);
        self::assertSame('230.00', $payment->fresh()->metadata['initial_cod_amount']);
        $replacement = $invoice->payments()->where('id', '!=', $payment->id)->sole();
        self::assertSame(PaymentStatus::AWAITING_CONFIRMATION, $replacement->status);
        self::assertSame('150.00', (string) $replacement->amount);
        $replacementIntent = $replacement->paymentIntent()->sole();
        self::assertSame('150.00', (string) $replacementIntent->amount);
        self::assertSame([(int) $survives->id], $replacementIntent->orderAllocations()->pluck('order_id')->all());
        $this->assertDatabaseHas('flash_sale_allocations', ['order_id' => $first->id, 'status' => FlashSaleAllocationStatus::RELEASED->value]);
        $this->assertDatabaseHas('flash_sale_allocations', ['order_id' => $survives->id, 'status' => FlashSaleAllocationStatus::COD_ACCEPTED->value]);

        app(PaymentServiceInterface::class)->approveManualCapture((int) $replacement->id, 'admin', 1);
        self::assertSame(OrderStatus::CONFIRMED, $survives->fresh()->status);
        self::assertNull($first->fresh()->settlement_review_at);
        self::assertSame(1, (int) $secondOffer->fresh()->sold_count);
        self::assertSame(0, (int) $offer->fresh()->sold_count);
    }

    public function test_zero_due_sibling_settles_without_collecting_the_cancelled_cod_amount(): void
    {
        [$cart, $offer] = $this->campaignCart();
        [$vendor, $freeOffer] = $this->addVendorOffer($cart, $offer, '0.00');
        app(CartServiceInterface::class)->recalculate($cart);
        $invoice = $this->checkoutInvoice('cod-free-child');
        $cancelled = $invoice->orders()->whereNull('vendor_id')->sole();
        $survives = $invoice->orders()->where('vendor_id', $vendor->id)->sole();

        app(OrderServiceInterface::class)->updateStatus($cancelled, OrderStatus::CANCELLED, $this->user, 'Customer cancelled one order');
        $this->assertDatabaseHas('payments', ['invoice_id' => $invoice->id, 'provider' => 'system_credit', 'amount' => '0.00']);
        self::assertSame(OrderStatus::CONFIRMED, $survives->fresh()->status);
        self::assertNull($cancelled->fresh()->settlement_review_at);
        self::assertSame(1, (int) $freeOffer->fresh()->sold_count);
        self::assertSame(0, (int) $offer->fresh()->sold_count);
    }

    public function test_bank_transfer_keeps_capacity_for_24_hours_then_cancels_unpaid_checkout(): void
    {
        $inventory = app(InventoryService::class);
        $this->app->instance(InventoryServiceInterface::class, $inventory);
        PaymentGatewayFactory::new()->bankTransfer()->create(['tenant_id' => $this->tenantId, 'sort_order' => 0, 'is_active' => 1]);
        [, $offer] = $this->campaignCart();
        $location = $inventory->getDefaultLocation($this->tenantId);
        $balance = $inventory->getOrCreateBalance((int) $offer->variant_id, (int) $location->id, $this->tenantId);
        $balance->forceFill(['on_hand' => 2])->save();
        $invoice = app(CheckoutServiceInterface::class)->checkout(
            $this->userId, $this->tenantId, 'bank-expiry', [...$this->validCheckoutData(), 'payment_method' => 'bank_transfer'],
        )->invoice;
        $order = $invoice->orders()->sole();
        $hold = InventoryReservation::query()->where('referenceable_id', $order->id)->sole();
        $this->assertDatabaseHas('flash_sale_allocations', ['order_id' => $order->id, 'status' => FlashSaleAllocationStatus::HELD->value]);

        $this->travel(23)->hours();
        $inventory->releaseExpiredReservations();
        app()->call([new ExpireFlashSaleAllocationsJob($this->tenantId), 'handle']);
        self::assertSame(OrderStatus::PENDING, $order->fresh()->status);
        self::assertSame(InventoryReservationStatus::ACTIVE, $hold->fresh()->status);

        $this->travel(2)->hours();
        app()->call([new ExpireFlashSaleAllocationsJob($this->tenantId), 'handle']);
        self::assertSame(InvoiceStatus::CANCELLED, $invoice->fresh()->status);
        self::assertSame(OrderStatus::CANCELLED, $order->fresh()->status);
        self::assertSame(InventoryReservationStatus::RELEASED, $hold->fresh()->status);
        self::assertSame([], app(FlashSaleAllocationInterface::class)->reservedQuantities($this->tenantId, [$offer->id]));
    }

    public function test_timely_bank_proof_protects_capacity_during_review(): void
    {
        Storage::fake(config('payment.proof_disk'));
        PaymentGatewayFactory::new()->bankTransfer()->create(['tenant_id' => $this->tenantId, 'is_active' => 1]);
        [, $offer] = $this->campaignCart();
        $invoice = app(CheckoutServiceInterface::class)->checkout(
            $this->userId, $this->tenantId, 'bank-proof', [...$this->validCheckoutData(), 'payment_method' => 'bank_transfer'],
        )->invoice;
        $payment = $invoice->payments()->sole();
        $order = $invoice->orders()->sole();

        $this->travel(23)->hours();
        app(PaymentServiceInterface::class)->uploadProof((int) $payment->id, $this->userId, UploadedFile::fake()->create('proof.pdf'));
        $this->travel(2)->hours();
        app()->call([new ExpireFlashSaleAllocationsJob($this->tenantId), 'handle']);
        self::assertSame(OrderStatus::PENDING, $order->fresh()->status);
        self::assertSame([$offer->id => 1], app(FlashSaleAllocationInterface::class)->reservedQuantities($this->tenantId, [$offer->id]));
    }

    public function test_expiry_retains_the_campaign_hold_for_an_unresolved_online_payment(): void
    {
        $this->mock(PaymentInitiatorInterface::class)->shouldReceive('initiate')
            ->andReturn(new PaymentInitiationResult(status: 'pending', redirectUrl: null));
        [, $offer] = $this->campaignCart();
        $invoice = $this->checkoutInvoice('online-expiry');
        $order = $invoice->orders()->sole();
        PaymentIntent::query()->create([
            'tenant_id' => $this->tenantId, 'invoice_id' => $invoice->id, 'provider' => 'paymob',
            'amount' => '80.00', 'currency_id' => $invoice->currency_id, 'status' => PaymentIntentStatus::PROCESSING,
        ]);

        $this->travel(16)->minutes();
        app()->call([new ExpireFlashSaleAllocationsJob($this->tenantId), 'handle']);
        self::assertSame(OrderStatus::PENDING, $order->fresh()->status);
        self::assertSame([$offer->id => 1], app(FlashSaleAllocationInterface::class)->reservedQuantities($this->tenantId, [$offer->id]));
    }

    public function test_capped_campaign_requires_an_account_for_promotional_pricing(): void
    {
        $this->user->forceFill(['is_guest' => 1])->save();
        [$cart] = $this->campaignCart(perBuyerLimit: 1);

        self::assertSame('sign_in_required', $cart->items()->sole()->flash_sale_offer['reason']);
        $guest = GuestShoppingSession::create([
            'tenant_id' => $this->tenantId, 'user_id' => $this->userId, 'token_hash' => hash('sha256', random_bytes(32)), 'expires_at' => now()->addDay(),
        ]);
        $result = app(CheckoutServiceInterface::class)->checkout($this->userId, $this->tenantId, 'guest-regular-price',
            [...$this->validCheckoutData(), 'payment_method' => 'cod'], $guest);
        self::assertSame('100.00', (string) $result->invoice->grand_total);
        $this->assertDatabaseCount('flash_sale_allocations', 0);
    }

    public function test_two_buyers_cannot_both_use_their_quote_for_the_final_unit(): void
    {
        [, $offer] = $this->campaignCart();
        $buyer = User::factory()->create(['tenant_id' => $this->tenantId]);
        $secondCart = Cart::create(['tenant_id' => $this->tenantId, 'user_id' => $buyer->id, 'currency_id' => 1, 'expires_at' => now()->addDay()]);
        $this->addCartItem($secondCart, $offer->variant, 1, '100.00');
        app(CartServiceInterface::class)->recalculate($secondCart);
        $quotes = app(CartQuoteInterface::class);
        $revision = $quotes->quote($secondCart, $quotes->priceLines($secondCart), '0.00')->revision;

        $this->checkoutInvoice('first-buyer');

        try {
            app(CheckoutServiceInterface::class)->checkout((int) $buyer->id, $this->tenantId, 'second-buyer', [
                ...$this->validCheckoutData(), ...$this->referenceFor($secondCart), 'quote_revision' => $revision,
            ]);
            self::fail('A stale last-unit quote created a second discounted order.');
        } catch (CheckoutValidationException $error) {
            self::assertSame('sold_out', $error->errors['flash_sale'][$offer->variant_id]);
            self::assertArrayHasKey('quote_revision', $error->errors);
        }

        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('flash_sale_allocations', 1);
    }

    public function test_non_stackable_flash_line_keeps_coupon_on_other_merchandise_and_first_order_redeems(): void
    {
        [$cart, $offer] = $this->campaignCart();
        $regular = $this->createActiveVariant();
        $this->addCartItem($cart, $regular, 1, '100.00');
        $coupon = Coupon::create([
            'tenant_id' => $this->tenantId, 'code' => 'FIRST10', 'type' => 'percentage',
            'value' => '10.00', 'is_active' => 1, 'is_stackable' => true, 'first_order_only' => true,
        ]);
        app(CartServiceInterface::class)->applyCoupon($cart, 'FIRST10');
        $invoice = $this->checkoutInvoice('flash-first-order');
        $order = $invoice->orders()->sole();
        $lines = $order->items()->get()->keyBy('variant_id');

        self::assertSame('170.00', (string) $invoice->grand_total);
        self::assertSame('0.00', $lines[$offer->variant_id]->coupon_discount);
        self::assertSame('10.00', $lines[$regular->id]->coupon_discount);
        $this->assertDatabaseHas('coupon_redemptions', ['coupon_id' => $coupon->id, 'invoice_id' => $invoice->id]);
    }

    public function test_alternate_billing_currency_converts_both_flash_price_and_vendor_markdown_cap(): void
    {
        config(['cart.default_currency' => 'USD']);
        [$cart, $offer] = $this->campaignCart();
        $currency = Currency::factory()->create(['code' => 'EGP', 'exchange_rate' => '50.000000']);
        $cart->update(['currency_id' => $currency->id]);
        $offer->forceFill(['max_markdown_per_unit' => '20.00'])->save();
        app(CartServiceInterface::class)->recalculate($cart);
        self::assertSame('4000.00', $cart->items()->sole()->flash_sale_offer['sale_price']);

        $invoice = $this->checkoutInvoice('alternate-flash-currency');
        self::assertSame('4000.00', (string) $invoice->grand_total);
        $this->assertDatabaseHas('flash_sale_allocations', [
            'currency_id' => $currency->id, 'flash_sale_product_id' => $offer->id, 'discount_amount' => '1000.00',
        ]);
    }

    /** @return array{Cart, FlashSaleProduct} */
    private function campaignCart(int $quantity = 1, ?int $perBuyerLimit = null): array
    {
        $variant = $this->createActiveVariant();
        $variant->product()->update(['published_at' => now()->subDay()]);
        $cart = $this->createCart();
        $this->addCartItem($cart, $variant, $quantity, '100.00');
        $sale = FlashSale::create([
            'tenant_id' => $this->tenantId, 'status' => FlashSaleStatus::DRAFT,
            'published_at' => now()->subDay(), 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(),
        ]);
        $offer = FlashSaleProduct::create([
            'tenant_id' => $this->tenantId, 'flash_sale_id' => $sale->id, 'variant_id' => $variant->id,
            'sale_price' => '80.00', 'stock_limit' => 1, 'per_buyer_limit' => $perBuyerLimit, 'is_active' => 1,
        ]);
        app(CartServiceInterface::class)->recalculate($cart);

        return [$cart, $offer];
    }

    /** @return array{Vendor, FlashSaleProduct} */
    private function addVendorOffer(Cart $cart, FlashSaleProduct $offer, string $salePrice): array
    {
        $vendor = Vendor::factory()->create();
        $variant = $this->createActiveVariant((int) $vendor->id);
        $variant->product()->update(['published_at' => now()->subDay()]);
        $this->addCartItem($cart, $variant, 1, '200.00');

        return [$vendor, FlashSaleProduct::create([
            'tenant_id' => $this->tenantId, 'flash_sale_id' => $offer->flash_sale_id, 'variant_id' => $variant->id,
            'sale_price' => $salePrice, 'stock_limit' => 1, 'is_active' => 1,
        ])];
    }
}
