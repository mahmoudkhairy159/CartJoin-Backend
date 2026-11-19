<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Contracts\SettledRefundLinesReadInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;
use Modules\Refund\Tests\Feature\Concerns\BuildsRefundFixtures;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

final class SettledRefundLinesReadTest extends TestCase
{
    use BuildsRefundFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRefundFixtures();
        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2026-11-20T12:00:00Z'));
    }

    private function receipt(): array
    {
        $vendor = Vendor::factory()->create();
        $order = $this->createOrder('100.00', vendorId: $vendor->id);
        $item = $this->createOrderItems($order, [['line_total' => '100.00', 'tax_amount' => '5.00', 'vendor_id' => $vendor->id]])[0];
        $refund = Refund::factory()->create(['tenant_id' => $this->tenantId, 'order_id' => $order->id, 'currency_id' => 1,
            'amount' => '20.00', 'status' => RefundStatus::PENDING, 'created_at' => '2026-11-01 10:00:00']);
        $line = RefundItem::create(['refund_id' => $refund->id, 'order_item_id' => $item->id, 'quantity' => 0, 'amount' => '15.00', 'tax_amount' => '5.00']);
        $settled = app(RefundServiceInterface::class)->markSucceeded($refund, 'controlled-source-confirmation');

        return [$vendor, $order, $item, $settled, $line];
    }

    public function test_real_success_records_settlement_clock_and_line_gross_without_commission_or_physical_return(): void
    {
        [$vendor, $order, $item, $refund, $line] = $this->receipt();
        self::assertNotNull($refund->settled_at);
        $reader = app(SettledRefundLinesReadInterface::class);
        $rows = $reader->forVendor($this->tenantId, $vendor->id, 1, '2026-11-20T00:00:00Z', '2026-11-21T00:00:00Z');
        self::assertCount(1, $rows);
        self::assertSame('20.00', $rows[0]['gross_amount']);
        self::assertSame($line->id, $rows[0]['id']);
        self::assertSame($order->id, $rows[0]['order_id']);
        self::assertSame(0, DB::table('commission_adjustments')->count());
        self::assertSame(0, $line->quantity);
        self::assertSame([], $reader->forVendor($this->tenantId, $vendor->id, 1, '2026-11-01T00:00:00Z', '2026-11-20T12:00:00Z'));
        self::assertSame('20.00', $reader->succeededGrossForItem($this->tenantId, $order->id, $item->id, 1));
    }

    public function test_historical_online_null_clock_uses_actual_success_history_not_creation_and_unknown_time_fails_closed(): void
    {
        [$vendor, $order, $item, $refund] = $this->receipt();
        DB::table('refunds')->where('id', $refund->id)->update(['settled_at' => null]);
        $reader = app(SettledRefundLinesReadInterface::class);
        self::assertCount(1, $reader->forVendor($this->tenantId, $vendor->id, 1, '2026-11-20', '2026-11-21'));
        self::assertSame([], $reader->forVendor($this->tenantId, $vendor->id, 1, '2026-11-01', '2026-11-02'));
        DB::table('refund_status_history')->where('refund_id', $refund->id)->delete();
        $this->expectException(\DomainException::class);
        $reader->forVendor($this->tenantId, $vendor->id, 1, '2026-11-20', '2026-11-21');
    }

    public function test_wrong_vendor_currency_or_pending_header_cannot_create_an_original_vendor_debit(): void
    {
        [$vendor, $order, $item, $refund] = $this->receipt();
        $other = Vendor::factory()->create();
        $reader = app(SettledRefundLinesReadInterface::class);
        self::assertSame([], $reader->forVendor($this->tenantId, $other->id, 1, '2026-11-20', '2026-11-21'));
        self::assertSame([], $reader->forVendor($this->tenantId, $vendor->id, 999, '2026-11-20', '2026-11-21'));
        DB::table('refunds')->where('id', $refund->id)->update(['status' => RefundStatus::FAILED->value]);
        self::assertSame([], $reader->forOriginalItems($this->tenantId, $vendor->id, 1, [['refund_id' => $refund->id, 'order_item_id' => $item->id]]));
    }
}
