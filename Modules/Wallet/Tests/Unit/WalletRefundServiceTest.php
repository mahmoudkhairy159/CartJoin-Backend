<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Unit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Wallet\App\Contracts\WalletAccountServiceInterface;
use Modules\Wallet\App\Contracts\WalletRefundInterface;
use Modules\Wallet\App\DTOs\Refund\SuccessfulWalletRefundData;
use Modules\Wallet\App\Enums\OrderWalletPaymentStatus;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;
use Modules\Wallet\App\Models\OrderWalletPayment;
use Modules\Wallet\App\Models\OrderWalletPaymentAllocation;
use Modules\Wallet\App\Models\WalletLedgerEntry;
use Modules\Wallet\App\Repositories\WalletAccountRepository;
use Tests\TestCase;

/**
 * Refund restoration and destination-credit exactly-once tests
 * (REQ-061-013 / REQ-061-014 / SC-005 / SC-008).
 *
 * Per project policy, tests are written but NOT executed without explicit
 * user confirmation.
 */
final class WalletRefundServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_redelivered_refund_success_restores_value_only_once(): void
    {
        [$accountId, $payment] = $this->capturedWalletOrder('40.00');
        $refund = app(WalletRefundInterface::class);

        $first = $refund->applySuccessfulRefund($this->refundData());
        $second = $refund->applySuccessfulRefund($this->refundData());

        $this->assertSame('40.00', $first->restoredWalletTenderAmount);

        // A redelivered success must add no value at all.
        $this->assertSame('0.00', $second->restoredWalletTenderAmount);

        $this->assertSame(
            1,
            WalletLedgerEntry::query()
                ->where('entry_type', WalletLedgerEntryType::REFUND_RESTORATION_CREDIT->value)
                ->count(),
        );

        // The regression: replay used to increment restored_amount without a
        // second credit, silently destroying headroom for later refunds and
        // breaking the reconciliation invariant
        // (sum allocation.restored_amount == sum restoration ledger).
        $allocation = OrderWalletPaymentAllocation::query()
            ->where('order_wallet_payment_id', $payment->id)
            ->firstOrFail();
        $this->assertSame('40.00', (string) $allocation->restored_amount);
        $this->assertSame('40.00', (string) $payment->fresh()->restored_amount);

        $this->assertSame('40.00', (string) app(WalletAccountRepository::class)->lockById(1, $accountId)->balance);
    }

    public function test_replaying_mixed_wallet_destination_keeps_both_original_components(): void
    {
        [$accountId, $payment] = $this->capturedWalletOrder('15.00');
        $service = app(WalletRefundInterface::class);
        $data = $this->refundData(RefundDestination::WALLET);
        $first = $service->applySuccessfulRefund($data);
        $second = $service->applySuccessfulRefund($data);
        $this->assertSame('15.00', $first->restoredWalletTenderAmount);
        $this->assertSame('25.00', $first->newRefundDestinationCreditAmount);
        $this->assertSame('0.00', $second->newRefundDestinationCreditAmount);
        $this->assertSame('15.00', $payment->fresh()->restored_amount);
        $this->assertSame('40.00', app(WalletAccountRepository::class)->lockById(1, $accountId)->balance);
    }

    public function test_wallet_destination_credit_is_posted_once(): void
    {
        $accountId = app(WalletAccountServiceInterface::class)->resolveOrCreate(1, 1, 1);
        $refund = app(WalletRefundInterface::class);

        $data = $this->refundData(destination: RefundDestination::WALLET, items: []);

        $first = $refund->applySuccessfulRefund($data);
        $second = $refund->applySuccessfulRefund($data);

        $this->assertSame('25.00', $first->newRefundDestinationCreditAmount);
        $this->assertSame('0.00', $second->newRefundDestinationCreditAmount);

        $this->assertSame(
            1,
            WalletLedgerEntry::query()
                ->where('entry_type', WalletLedgerEntryType::REFUND_CREDIT->value)
                ->count(),
        );
        $this->assertSame('25.00', (string) app(WalletAccountRepository::class)->lockById(1, $accountId)->balance);
    }

    /**
     * A captured Wallet-funded order with one allocated line, funded so the
     * restoration credit has a real account to land on.
     *
     * @return array{0: int, 1: OrderWalletPayment}
     */
    private function capturedWalletOrder(string $walletAmount): array
    {
        $accountId = app(WalletAccountServiceInterface::class)->resolveOrCreate(1, 1, 1);
        $key = (string) Str::uuid();

        $payment = OrderWalletPayment::query()->create([
            'public_id' => $key,
            'tenant_id' => 1,
            'user_id' => 1,
            'currency_id' => 1,
            'order_id' => 900,
            'wallet_account_id' => $accountId,
            'wallet_hold_id' => 900,
            'status' => OrderWalletPaymentStatus::CAPTURED->value,
            'eligible_remainder' => $walletAmount,
            'wallet_amount' => $walletAmount,
            'external_amount' => '0.00',
            'captured_amount' => $walletAmount,
            'restored_amount' => '0.00',
            'idempotency_key' => 'refund-test:'.$key,
            'source_event_key' => 'refund-test:'.$key,
            'payload_hash' => hash('sha256', $key),
            'captured_at' => now(),
        ]);

        OrderWalletPaymentAllocation::query()->create([
            'tenant_id' => 1,
            'order_wallet_payment_id' => $payment->id,
            'order_item_id' => 901,
            'vendor_id' => null,
            'allocated_amount' => $walletAmount,
            'restored_amount' => '0.00',
            'allocation_rank' => 1,
        ]);

        return [$accountId, $payment];
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $items
     */
    private function refundData(
        RefundDestination $destination = RefundDestination::ORIGINAL_PAYMENT,
        ?array $items = null,
    ): SuccessfulWalletRefundData {
        return new SuccessfulWalletRefundData(
            tenantId: 1,
            userId: 1,
            orderId: 900,
            refundId: 700,
            currencyId: 1,
            destination: $destination,
            successfulTotal: $items === [] ? '25.00' : '40.00',
            items: $items ?? [[
                'refund_item_id' => 1,
                'order_item_id' => 901,
                'quantity' => 1,
                'net_amount' => '40.00',
                'tax_amount' => '0.00',
                'original_line_amount' => '40.00',
            ]],
            correlationId: 'refund:700',
        );
    }
}
