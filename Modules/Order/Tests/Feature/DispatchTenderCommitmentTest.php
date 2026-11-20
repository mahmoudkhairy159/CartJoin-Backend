<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Modules\Currency\App\Models\Currency;
use Modules\GiftCard\App\Contracts\GiftCardServiceInterface;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Models\InventoryReservation;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Loyalty\App\Contracts\LoyaltyCheckoutInterface;
use Modules\Loyalty\App\DTOs\OrderLoyaltyRedemptionResult;
use Modules\Order\App\Contracts\FulfillmentPaymentPolicyInterface;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Enums\ShippingStatus;
use Modules\Order\App\Exceptions\InvalidOrderStatusTransitionException;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Models\Payment;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Modules\Wallet\App\Contracts\WalletCheckoutInterface;
use Modules\Wallet\App\DTOs\Checkout\WalletAttachOrderData;
use Modules\Wallet\App\DTOs\Checkout\WalletCaptureResult;
use Modules\Wallet\App\Enums\WalletAccountStatus;
use Modules\Wallet\App\Enums\WalletHoldStatus;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Models\WalletHold;
use Modules\Wallet\App\Support\SourceEventKeyBuilder;
use Tests\TestCase;

final class DispatchTenderCommitmentTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Order $order;

    private OrderItem $item;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        Event::fake();
        $this->tenant = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        $currency = Currency::factory()->create();
        $user = User::factory()->create(['tenant_id' => null]);
        $this->order = Order::factory()->confirmed()->create(['tenant_id' => $this->tenant->id,
            'user_id' => $user->id, 'vendor_id' => null, 'currency_id' => $currency->id,
            'wallet_total' => '0.00', 'gift_card_total' => '0.00', 'loyalty_discount_total' => '0.00',
            'grand_total' => '100.00', 'external_payment_due' => '100.00', 'payment_status' => PaymentStatus::AWAITING_CONFIRMATION]);
        $product = Product::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => null]);
        $variant = ProductVariant::factory()->create(['tenant_id' => $this->tenant->id, 'product_id' => $product->id]);
        $this->item = OrderItem::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $this->order->id,
            'product_id' => $product->id, 'variant_id' => $variant->id, 'vendor_id' => null, 'quantity' => 1, 'line_total' => '100.00']);
        Payment::factory()->cod()->awaitingConfirmation()->create(['tenant_id' => $this->tenant->id,
            'order_id' => $this->order->id, 'currency_id' => $currency->id, 'amount' => '100.00']);
    }

    protected function tearDown(): void
    {
        app(TenantContextInterface::class)->end();
        parent::tearDown();
    }

    private function stock(bool $failure = false): void
    {
        $inventory = $this->mock(InventoryServiceInterface::class);
        if ($failure) {
            $inventory->shouldReceive('reserve')->once()->andThrow(new \DomainException('Synthetic unavailable stock'));
        } else {
            $inventory->shouldReceive('reserve')->andReturn(new InventoryReservation);
            $inventory->shouldReceive('confirmReservation')->andReturnNull();
        }
    }

    private function dispatch(): void
    {
        app(OrderServiceInterface::class)->prepareForDispatch($this->tenant->id, $this->order->id);
    }

    public function test_mixed_tenders_commit_once_without_collecting_cod_and_use_frozen_seller(): void
    {
        $this->stock();
        $this->order->update(['wallet_total' => '20.00', 'gift_card_total' => '10.00', 'loyalty_discount_total' => '5.00']);
        Payment::query()->update(['amount' => '70.00']);
        // A mutable product seller must not turn a store-owned purchase into a vendor allocation.
        DB::table('products')->where('id', $this->item->product_id)->update(['vendor_id' => 456]);
        $this->mock(WalletCheckoutInterface::class)->shouldReceive('capture')->once()
            ->with(\Mockery::on(fn ($data) => $data->items[0]['vendor_id'] === null))
            ->andReturn(new WalletCaptureResult('tender', '20.00', 'entry', '80.00', '0.00'));
        $this->mock(GiftCardServiceInterface::class)->shouldReceive('consumeOrder')->once()
            ->with($this->tenant->id, $this->order->id, 'order-confirmed:'.$this->order->id, '10.00');
        $this->mock(LoyaltyCheckoutInterface::class)->shouldReceive('consume')->once()
            ->with($this->tenant->id, $this->order->id, 'order-confirmed:'.$this->order->id,
                \Mockery::on(fn ($items) => $items[0]['vendor_id'] === null))
            ->andReturn(new OrderLoyaltyRedemptionResult(500, '5.00', 'redemption'));
        $this->dispatch();
        $first = $this->order->fresh()->internal_tenders_committed_at;
        $this->dispatch();
        self::assertNotNull($first);
        self::assertTrue($first->eq($this->order->fresh()->internal_tenders_committed_at));
        self::assertSame(PaymentStatus::AWAITING_CONFIRMATION, $this->order->fresh()->payment_status);
        self::assertSame(ShippingStatus::PENDING, $this->order->fresh()->shipping_status);
        self::assertNull($this->order->fresh()->settlement_completed_at);
    }

    public function test_missing_loyalty_reservation_cannot_silently_fund_a_purchased_discount(): void
    {
        $this->order->update(['loyalty_discount_total' => '5.00']);
        try {
            $this->dispatch();
            self::fail('Expected a tender mismatch');
        } catch (\DomainException $e) {
            self::assertStringContainsString('Loyalty commitment', $e->getMessage());
        }
        self::assertNull($this->order->fresh()->internal_tenders_committed_at);
        self::assertSame(ShippingStatus::PENDING, $this->order->fresh()->shipping_status);
    }

    public function test_wallet_amount_mismatch_rolls_back_the_dispatch(): void
    {
        $this->order->update(['wallet_total' => '20.00']);
        Payment::query()->update(['amount' => '80.00']);
        $this->mock(WalletCheckoutInterface::class)->shouldReceive('capture')->once()
            ->andReturn(new WalletCaptureResult('tender', '19.99', 'entry', '80.01', '0.00'));
        $this->expectException(\Modules\Wallet\App\Exceptions\WalletStateConflictException::class);
        $this->dispatch();
    }

    public function test_bank_transfer_awaiting_approval_cannot_release_internal_credit_or_stock(): void
    {
        Payment::query()->update(['provider' => PaymentGatewayProvider::BANK_TRANSFER]);
        $this->mock(WalletCheckoutInterface::class)->shouldNotReceive('capture');
        $this->mock(InventoryServiceInterface::class)->shouldNotReceive('reserve');
        $this->expectException(InvalidOrderStatusTransitionException::class);
        $this->dispatch();
    }

    private function walletHold(): array
    {
        $account = WalletAccount::create(['public_id' => (string) Str::uuid(), 'tenant_id' => $this->tenant->id,
            'user_id' => $this->order->user_id, 'currency_id' => $this->order->currency_id, 'balance' => '100.00',
            'held_balance' => '20.00', 'status' => WalletAccountStatus::ACTIVE, 'lock_version' => 0]);
        $hold = WalletHold::create(['public_id' => (string) Str::uuid(), 'tenant_id' => $this->tenant->id,
            'wallet_account_id' => $account->id, 'currency_id' => $this->order->currency_id, 'amount' => '20.00',
            'status' => WalletHoldStatus::ACTIVE, 'idempotency_key' => 'cart-hold:77', 'source_event_key' => 'cart-hold:77',
            'payload_hash' => SourceEventKeyBuilder::payloadHash('fixture'), 'cart_id' => 77,
            'payment_attempt_key' => 'attempt77', 'expires_at' => now()->addMinutes(30)]);
        $this->order->update(['wallet_total' => '20.00', 'external_payment_due' => '80.00']);
        Payment::query()->update(['amount' => '80.00']);
        app(WalletCheckoutInterface::class)->attachOrder(new WalletAttachOrderData($this->tenant->id,
            $this->order->user_id, $this->order->id, $this->order->currency_id, '100.00', '20.00', '80.00',
            'attach:77', 'attach:77', SourceEventKeyBuilder::payloadHash('attach'), 77, 'attempt77'));

        return [$account, $hold];
    }

    public function test_real_wallet_debit_and_hold_commit_once_then_later_paid_settlement_reuses_them(): void
    {
        $this->stock();
        [$account, $hold] = $this->walletHold();
        $this->dispatch();
        $this->dispatch();
        self::assertSame('80.00', $account->fresh()->balance);
        self::assertSame('0.00', $account->fresh()->held_balance);
        self::assertSame(WalletHoldStatus::CAPTURED, $hold->fresh()->status);
        $this->order->update(['payment_status' => PaymentStatus::PAID]);
        app(OrderServiceInterface::class)->confirmOrder($this->order);
        self::assertSame('80.00', $account->fresh()->balance);
        self::assertNotNull($this->order->fresh()->settlement_completed_at);
        self::assertSame(PaymentStatus::PAID, $this->order->fresh()->payment_status);
    }

    public function test_a_captured_order_cannot_be_compensated_outside_its_refund_journal(): void
    {
        $this->stock();
        [$account, $hold] = $this->walletHold();
        $this->dispatch();
        $data = new \Modules\Wallet\App\DTOs\Ledger\ReverseWalletEntryData(
            $this->tenant->id, $hold->fresh()->captured_ledger_entry_id, 'reverse-paid', 'reverse-paid', hash('sha256', 'reverse-paid'),
        );
        try {
            app(\Modules\Wallet\App\Contracts\WalletLedgerServiceInterface::class)->reverse($data);
            self::fail('A checkout debit must be restored by its refund allocation.');
        } catch (\Modules\Wallet\App\Exceptions\WalletStateConflictException $error) {
            self::assertSame('wallet-recovery-required', $error->getErrorCode());
            self::assertSame('80.00', (string) $account->fresh()->balance);
        }
    }

    public function test_stock_failure_rolls_back_real_wallet_debit_hold_and_commit_marker(): void
    {
        [$account, $hold] = $this->walletHold();
        $this->stock(true);
        try {
            $this->dispatch();
            self::fail('Expected stock failure');
        } catch (\DomainException) {
        }
        self::assertSame('100.00', $account->fresh()->balance);
        self::assertSame('20.00', $account->fresh()->held_balance);
        self::assertSame(WalletHoldStatus::ACTIVE, $hold->fresh()->status);
        self::assertNull($this->order->fresh()->internal_tenders_committed_at);
        self::assertSame(ShippingStatus::PENDING, $this->order->fresh()->shipping_status);
    }

    public function test_expired_wallet_hold_cannot_dispatch(): void
    {
        [$account, $hold] = $this->walletHold();
        $hold->update(['expires_at' => now()->subMinute()]);
        try {
            $this->dispatch();
            self::fail('Expected expired hold conflict');
        } catch (WalletStateConflictException) {
        }
        self::assertSame('100.00', $account->fresh()->balance);
        self::assertNull($this->order->fresh()->internal_tenders_committed_at);
    }

    public function test_cod_amount_must_cover_the_exact_external_remainder(): void
    {
        Payment::query()->update(['amount' => '0.01']);
        $this->expectException(InvalidOrderStatusTransitionException::class);
        $this->dispatch();
    }

    public function test_migration_reversal_preserves_purchases_and_does_not_invent_legacy_discounts(): void
    {
        $migration = require base_path('Modules/Order/Database/migrations/2026_11_18_235200_add_internal_tender_commitment_to_orders.php');
        $migration->down();
        self::assertSame(1, Order::count());
        self::assertSame(1, OrderItem::count());
        $migration->up();
        self::assertNull($this->order->fresh()->loyalty_discount_total);
        self::assertNull($this->order->fresh()->internal_tenders_committed_at);
    }

    public function test_invoice_cod_amount_covers_all_active_seller_groups_not_just_the_current_order(): void
    {
        $invoice = Invoice::create(['tenant_id' => $this->tenant->id,
            'user_id' => $this->order->user_id, 'currency_id' => $this->order->currency_id,
            'invoice_number' => 'INV-COD-'.Str::uuid(), 'series' => 'standard', 'idempotency_key' => (string) Str::uuid(),
            'subtotal' => '150.00', 'discount_total' => '0.00', 'tax_total' => '0.00', 'shipping_total' => '0.00',
            'grand_total' => '150.00', 'tax_rate' => '0.00', 'status' => InvoiceStatus::ISSUED,
            'issued_at' => now()]);
        $this->order->update(['invoice_id' => $invoice->id]);
        $other = Order::factory()->confirmed()->create(['tenant_id' => $this->tenant->id, 'invoice_id' => $invoice->id,
            'currency_id' => $this->order->currency_id, 'grand_total' => '50.00', 'wallet_total' => '10.00',
            'gift_card_total' => '0.00']);
        Payment::factory()->cod()->awaitingConfirmation()->create(['tenant_id' => $this->tenant->id,
            'order_id' => null, 'invoice_id' => $invoice->id, 'currency_id' => $this->order->currency_id, 'amount' => '140.00']);
        $policy = app(FulfillmentPaymentPolicyInterface::class);
        self::assertTrue($policy->mayRelease($this->order->fresh()));
        $other->update(['status' => OrderStatus::CANCELLED]);
        self::assertFalse($policy->mayRelease($this->order->fresh()));
    }

    public function test_legacy_order_payment_keeps_its_own_amount_basis_even_with_a_parent_invoice(): void
    {
        $invoice = Invoice::create(['tenant_id' => $this->tenant->id,
            'user_id' => $this->order->user_id, 'currency_id' => $this->order->currency_id,
            'invoice_number' => 'INV-LEGACY-'.Str::uuid(), 'series' => 'standard', 'idempotency_key' => (string) Str::uuid(),
            'subtotal' => '150.00', 'discount_total' => '0.00', 'tax_total' => '0.00', 'shipping_total' => '0.00',
            'grand_total' => '150.00', 'tax_rate' => '0.00', 'status' => InvoiceStatus::ISSUED, 'issued_at' => now()]);
        $this->order->update(['invoice_id' => $invoice->id]);
        Order::factory()->confirmed()->create(['tenant_id' => $this->tenant->id, 'invoice_id' => $invoice->id,
            'currency_id' => $this->order->currency_id, 'grand_total' => '50.00']);
        self::assertTrue(app(FulfillmentPaymentPolicyInterface::class)->mayRelease($this->order->fresh()));
    }

    public function test_generic_status_change_cannot_bypass_the_internal_tender_gate(): void
    {
        $this->order->update(['status' => OrderStatus::PROCESSING, 'loyalty_discount_total' => '5.00']);
        try {
            app(OrderServiceInterface::class)->updateStatus($this->order, OrderStatus::SHIPPED,
                new TenantAdmin);
            self::fail('Expected missing credit to block the direct status route');
        } catch (InvalidOrderStatusTransitionException) {
        }
        self::assertSame(OrderStatus::PROCESSING, $this->order->fresh()->status);
        self::assertSame(0, $this->order->statusHistory()->count());
        self::assertNull($this->order->fresh()->internal_tenders_committed_at);
    }
}
