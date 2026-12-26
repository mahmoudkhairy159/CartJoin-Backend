<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Models\Order;
use Modules\Shipping\App\Enums\ShipmentEvidenceSource;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentFulfillmentEvidence;
use Modules\Tenant\App\Models\Tenant;
use Modules\Wallet\App\DTOs\Checkout\WalletCaptureData;
use Modules\Wallet\App\DTOs\Checkout\WalletOrderReleaseData;
use Modules\Wallet\App\Enums\OrderWalletPaymentStatus;
use Modules\Wallet\App\Enums\WalletAccountStatus;
use Modules\Wallet\App\Enums\WalletHoldStatus;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;
use Modules\Wallet\App\Jobs\ExpireWalletHoldsJob;
use Modules\Wallet\App\Models\OrderWalletPayment;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Models\WalletHold;
use Modules\Wallet\App\Services\WalletCheckoutService;
use Tests\TestCase;

final class PhysicalTenderRetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_retained_partial_test_handoff_preserves_expired_order_hold_and_held_projection(): void
    {
        [$order, $hold, $account] = $this->fixture();
        $this->evidence($order);
        $service = app(WalletCheckoutService::class);
        $service->expireHold($hold);
        $service->releaseOrder(new WalletOrderReleaseData((int) $order->tenant_id, (int) $order->id, 'retention-release'));
        self::assertSame(WalletHoldStatus::ACTIVE, $hold->fresh()->status);
        self::assertSame('20.00', (string) $account->fresh()->held_balance);
        self::assertSame(OrderStatus::PROCESSING, $order->fresh()->status);
        OrderWalletPayment::create(['public_id' => (string) Str::uuid(), 'tenant_id' => $order->tenant_id,
            'order_id' => $order->id, 'user_id' => $order->user_id, 'currency_id' => $order->currency_id,
            'wallet_account_id' => $account->id, 'wallet_hold_id' => $hold->id,
            'status' => OrderWalletPaymentStatus::RESERVED,
            'eligible_remainder' => '20.00', 'wallet_amount' => '20.00', 'external_amount' => '0.00',
            'idempotency_key' => 'retained-payment', 'source_event_key' => 'retained-payment', 'payload_hash' => hash('sha256', 'retained')]);
        try {
            $service->capture(new WalletCaptureData($order->tenant_id, $order->id, $order->currency_id, 'expired-capture'));
            self::fail('A retained obligation must not reauthorize an expired hold.');
        } catch (WalletStateConflictException $exception) {
            self::assertSame('wallet-hold-expired', $exception->getErrorCode());
        }
        self::assertSame('100.00', (string) $account->fresh()->balance);
    }

    public function test_editable_shipment_status_alone_does_not_retain_funds_and_cart_only_expiry_is_independent(): void
    {
        [$order, $hold, $account] = $this->fixture();
        Shipment::create(['tenant_id' => $order->tenant_id, 'order_id' => $order->id, 'status' => ShipmentStatus::DISPATCHED]);
        $payment = OrderWalletPayment::create(['public_id' => (string) Str::uuid(), 'tenant_id' => $order->tenant_id,
            'order_id' => $order->id, 'user_id' => $order->user_id, 'currency_id' => $order->currency_id,
            'wallet_account_id' => $account->id, 'wallet_hold_id' => $hold->id, 'status' => OrderWalletPaymentStatus::RESERVED,
            'eligible_remainder' => '20.00', 'wallet_amount' => '20.00', 'external_amount' => '0.00',
            'idempotency_key' => 'expiring-tender', 'source_event_key' => 'expiring-tender', 'payload_hash' => hash('sha256', 'expiring')]);
        app(WalletCheckoutService::class)->expireHold($hold);
        self::assertSame(WalletHoldStatus::EXPIRED, $hold->fresh()->status);
        self::assertSame(OrderWalletPaymentStatus::RELEASED, $payment->fresh()->status);
        self::assertSame('0.00', (string) $account->fresh()->held_balance);

        [$other, $cart, $cartAccount] = $this->fixture();
        $this->evidence($other);
        $cart->update(['order_id' => null, 'cart_id' => 77]);
        app(WalletCheckoutService::class)->expireHold($cart);
        self::assertSame(WalletHoldStatus::EXPIRED, $cart->fresh()->status);
        self::assertSame('0.00', (string) $cartAccount->fresh()->held_balance);
    }

    public function test_scheduled_expiry_only_releases_the_selected_store_and_can_replay(): void
    {
        [$foreignOrder, $foreignHold, $foreignAccount] = $this->fixture();
        [$order, $hold, $account] = $this->fixture();
        $job = new ExpireWalletHoldsJob((int) $order->tenant_id);
        app()->call([$job, 'handle']);
        app()->call([$job, 'handle']);

        self::assertSame(WalletHoldStatus::EXPIRED, $hold->fresh()->status);
        self::assertSame('0.00', (string) $account->fresh()->held_balance);
        app(TenantContextInterface::class)->central(function () use ($foreignOrder, $foreignHold, $foreignAccount): void {
            self::assertSame($foreignOrder->tenant_id, $foreignHold->fresh()->tenant_id);
            self::assertSame(WalletHoldStatus::ACTIVE, $foreignHold->fresh()->status);
            self::assertSame('20.00', (string) $foreignAccount->fresh()->held_balance);
        });
    }

    private function fixture(): array
    {
        $tenant = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $order = Order::factory()->create(['tenant_id' => $tenant->id, 'status' => OrderStatus::PROCESSING, 'wallet_total' => '20.00']);
        $account = WalletAccount::create(['tenant_id' => $tenant->id, 'public_id' => (string) Str::uuid(),
            'user_id' => $order->user_id, 'currency_id' => $order->currency_id, 'status' => WalletAccountStatus::ACTIVE,
            'balance' => '100.00', 'held_balance' => '20.00', 'lock_version' => 0]);
        $hold = WalletHold::create(['tenant_id' => $tenant->id, 'public_id' => (string) Str::uuid(),
            'wallet_account_id' => $account->id, 'currency_id' => $order->currency_id, 'order_id' => $order->id,
            'amount' => '20.00', 'status' => WalletHoldStatus::ACTIVE, 'idempotency_key' => (string) Str::uuid(),
            'source_event_key' => (string) Str::uuid(), 'payload_hash' => hash('sha256', 'fixture'), 'expires_at' => now()->subMinute()]);

        return [$order, $hold, $account];
    }

    private function evidence(Order $order): void
    {
        $shipment = Shipment::create(['tenant_id' => $order->tenant_id, 'order_id' => $order->id, 'status' => ShipmentStatus::PACKED]);
        ShipmentFulfillmentEvidence::create(['tenant_id' => $order->tenant_id, 'order_id' => $order->id, 'shipment_id' => $shipment->id,
            'source' => ShipmentEvidenceSource::STORE_CONFIRMATION, 'source_reference' => 'test-retained', 'source_key' => hash('sha256', (string) $shipment->id),
            'payload_hash' => hash('sha256', 'retained'), 'status' => ShipmentStatus::DISPATCHED, 'is_test' => 1, 'recorded_at' => now()]);
    }
}
