<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Unit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Wallet\App\Enums\OrderWalletPaymentStatus;
use Modules\Wallet\App\Exceptions\WalletInvalidAmountException;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;
use Modules\Wallet\App\Models\OrderWalletPayment;
use Modules\Wallet\App\Models\OrderWalletPaymentAllocation;
use Modules\Wallet\App\Services\WalletOrderAllocationService;
use Modules\Wallet\App\Support\Money;
use Tests\TestCase;

/**
 * Deterministic largest-remainder allocation tests (REQ-061-012).
 *
 * Per project policy, tests are written but NOT executed without explicit
 * user confirmation.
 */
final class WalletOrderAllocationServiceTest extends TestCase
{
    use RefreshDatabase;

    private WalletOrderAllocationService $service;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(WalletOrderAllocationService::class);
    }

    public function test_allocations_always_sum_to_the_captured_amount(): void
    {
        // 10.00 over three equal lines cannot divide evenly: 3.33 + 3.33 + 3.33
        // leaves one residual cent that must land on exactly one line.
        $payment = $this->payment('10.00');

        $allocations = $this->service->allocate($payment, [
            ['order_item_id' => 11, 'vendor_id' => null, 'line_amount' => '10.00'],
            ['order_item_id' => 12, 'vendor_id' => null, 'line_amount' => '10.00'],
            ['order_item_id' => 13, 'vendor_id' => null, 'line_amount' => '10.00'],
        ]);

        $this->assertSame('10.00', $this->sum($allocations));
        $this->assertSame('10.00', $this->persistedSum($payment));
    }

    public function test_shipping_cents_have_their_own_restoration_headroom(): void
    {
        $payment = $this->payment('5.00');
        $items = $this->service->allocate($payment, [
            ['order_item_id' => 21, 'vendor_id' => null, 'line_amount' => '6.00'],
            ['component' => 'shipping', 'line_amount' => '4.00'],
        ]);

        self::assertSame('3.00', $items[0]['allocated_amount']);
        self::assertSame('2.00', $payment->fresh()->shipping_allocated_amount);
        self::assertSame('0.00', $payment->fresh()->shipping_restored_amount);
    }

    public function test_no_line_receives_more_than_a_cent_above_its_proportional_share(): void
    {
        // The regression case: a large first line and a tiny trailing line.
        // Dumping the whole residual on the last line would have given item 22
        // far more than its ~0.10 share, capping every later proportional
        // refund restoration on the other lines.
        $payment = $this->payment('100.00');

        $this->service->allocate($payment, [
            ['order_item_id' => 21, 'vendor_id' => null, 'line_amount' => '999.00'],
            ['order_item_id' => 22, 'vendor_id' => null, 'line_amount' => '1.00'],
        ]);

        $allocations = OrderWalletPaymentAllocation::query()
            ->where('order_wallet_payment_id', $payment->id)
            ->pluck('allocated_amount', 'order_item_id');

        // 1.00 / 1000.00 * 100.00 = 0.10 exactly.
        $this->assertTrue(
            Money::lte((string) $allocations[22], '0.11'),
            'The trailing line must stay within one cent of its proportional share.'
        );
        $this->assertSame('100.00', $this->persistedSum($payment));
    }

    public function test_allocation_is_deterministic_for_the_same_input(): void
    {
        $items = [
            ['order_item_id' => 31, 'vendor_id' => null, 'line_amount' => '5.00'],
            ['order_item_id' => 32, 'vendor_id' => null, 'line_amount' => '5.00'],
            ['order_item_id' => 33, 'vendor_id' => null, 'line_amount' => '5.00'],
        ];

        $first = $this->service->allocate($this->payment('1.00'), $items);
        $second = $this->service->allocate($this->payment('1.00'), $items);

        $this->assertSame(
            array_column($first, 'allocated_amount', 'order_item_id'),
            array_column($second, 'allocated_amount', 'order_item_id'),
        );
    }

    public function test_capture_above_all_eligible_lines_is_a_tender_mismatch(): void
    {
        $payment = $this->payment('50.00');

        $this->expectException(WalletStateConflictException::class);
        $this->service->allocate($payment, [
            ['order_item_id' => 41, 'vendor_id' => null, 'line_amount' => '10.00'],
        ]);
    }

    public function test_duplicate_order_item_is_rejected(): void
    {
        $payment = $this->payment('10.00');

        $this->expectException(WalletInvalidAmountException::class);
        $this->service->allocate($payment, [
            ['order_item_id' => 51, 'vendor_id' => null, 'line_amount' => '10.00'],
            ['order_item_id' => 51, 'vendor_id' => null, 'line_amount' => '10.00'],
        ]);
    }

    /** @param array<int, array{allocated_amount: string}> $allocations */
    private function sum(array $allocations): string
    {
        $total = Money::zero();
        foreach ($allocations as $allocation) {
            $total = Money::add($total, $allocation['allocated_amount']);
        }

        return $total;
    }

    private function persistedSum(OrderWalletPayment $payment): string
    {
        return bcadd((string) OrderWalletPaymentAllocation::query()
            ->where('order_wallet_payment_id', $payment->id)
            ->sum('allocated_amount'), '0', 2);
    }

    /**
     * A minimal captured tender row. The test connection runs with
     * DB_FOREIGN_KEYS=false (phpunit.xml), so synthetic order/hold ids are
     * sufficient to exercise the allocation arithmetic in isolation.
     */
    private function payment(string $capturedAmount): OrderWalletPayment
    {
        $key = (string) Str::uuid();
        $this->sequence++;

        return OrderWalletPayment::query()->create([
            'public_id' => $key,
            'tenant_id' => 1,
            'user_id' => 1,
            'currency_id' => 1,
            'order_id' => $this->sequence,
            'wallet_account_id' => 1,
            'wallet_hold_id' => $this->sequence,
            'status' => OrderWalletPaymentStatus::CAPTURED->value,
            'eligible_remainder' => $capturedAmount,
            'wallet_amount' => $capturedAmount,
            'external_amount' => '0.00',
            'captured_amount' => $capturedAmount,
            'restored_amount' => '0.00',
            'idempotency_key' => 'alloc-test:'.$key,
            'source_event_key' => 'alloc-test:'.$key,
            'payload_hash' => hash('sha256', $key),
        ]);
    }
}
