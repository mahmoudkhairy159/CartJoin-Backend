<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Currency\App\Models\Currency;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;
use Modules\Refund\Tests\Feature\Concerns\BuildsRefundFixtures;
use Modules\Wallet\App\Contracts\WalletCashbackInterface;
use Modules\Wallet\App\Models\WalletCashbackGrant;
use Modules\Wallet\App\Models\WalletLedgerEntry;
use Tests\TestCase;

final class WalletCashbackTest extends TestCase
{
    use BuildsRefundFixtures, RefreshDatabase;

    public function test_delivery_posts_once_and_a_settled_partial_refund_reverses_the_original_rate(): void
    {
        $this->setUpRefundFixtures();
        if (! Currency::withoutGlobalScopes()->whereKey(1)->exists()) {
            Currency::factory()->create(['id' => 1]);
        }
        $service = app(WalletCashbackInterface::class);
        $oldOrder = $this->createOrder('10.00');
        $oldOrder->forceFill(['settlement_completed_at' => now(), 'is_guest_checkout' => 0])->save();
        $service->configure($this->tenantId, 1, 1000, 1);
        $service->reconcile($this->tenantId, $oldOrder->id);
        self::assertSame(0, WalletCashbackGrant::count());

        $order = $this->createOrder('100.00');
        $order->forceFill(['shipping_total' => '10.00', 'wallet_total' => '20.00', 'external_payment_due' => '80.00',
            'settlement_completed_at' => now(), 'is_guest_checkout' => 0, 'pricing_snapshot_version' => null])->save();
        $item = $this->createOrderItems($order, [['line_total' => '90.00', 'tax_amount' => '10.00']])[0];
        $service->configure($this->tenantId, 1, 0, 1);
        $service->reconcile($this->tenantId, $order->id);
        self::assertSame('6.40', WalletCashbackGrant::sole()->expected_amount);
        self::assertSame('0.00', WalletCashbackGrant::sole()->posted_amount);

        $order->statusHistory()->create(['tenant_id' => $this->tenantId, 'to_status' => 'delivered', 'is_test' => 0]);
        $service->reconcile($this->tenantId, $order->id);
        $service->reconcile($this->tenantId, $order->id);
        self::assertSame('6.40', WalletCashbackGrant::sole()->posted_amount);
        $refund = Refund::factory()->create(['tenant_id' => $this->tenantId, 'order_id' => $order->id,
            'currency_id' => 1, 'status' => RefundStatus::SUCCEEDED, 'amount' => '45.00', 'shipping_amount' => '0.00']);
        RefundItem::create(['refund_id' => $refund->id, 'order_item_id' => $item->id, 'quantity' => 0,
            'amount' => '40.00', 'tax_amount' => '5.00']);
        $service->reconcile($this->tenantId, $order->id);
        $service->reconcile($this->tenantId, $order->id);
        self::assertSame('3.20', WalletCashbackGrant::sole()->posted_amount);
        self::assertSame(2, WalletLedgerEntry::where('source_type', 'wallet_cashback_grant')->count());
    }
}
