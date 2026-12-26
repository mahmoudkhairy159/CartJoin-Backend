<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use Modules\Wallet\App\Contracts\OrderWalletPaymentAllocationRepositoryInterface;
use Modules\Wallet\App\Contracts\OrderWalletPaymentRepositoryInterface;
use Modules\Wallet\App\Contracts\WalletOrderAllocationServiceInterface;
use Modules\Wallet\App\Exceptions\WalletInvalidAmountException;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;
use Modules\Wallet\App\Models\OrderWalletPayment;
use Modules\Wallet\App\Support\Money;

/**
 * Deterministic order-item/vendor Wallet allocation (T069).
 *
 * Distributes the captured Wallet amount across order lines proportionally,
 * using largest-remainder rounding so the final eligible line absorbs any
 * residual cent. Each allocation carries restoration headroom tracking.
 *
 * @param  array<int, array{order_item_id: int, vendor_id: ?int, line_amount: string, quantity?: int}>  $items
 */
final class WalletOrderAllocationService implements WalletOrderAllocationServiceInterface
{
    public function __construct(
        private readonly OrderWalletPaymentRepositoryInterface $payments,
        private readonly OrderWalletPaymentAllocationRepositoryInterface $allocations,
    ) {}

    /**
     * @param  array<int, array{order_item_id: int, vendor_id: ?int, line_amount: string}>  $items
     * @return array<int, array{order_item_id: int, vendor_id: ?int, allocated_amount: string, allocation_rank: int}>
     */
    public function allocate(OrderWalletPayment $payment, array $items): array
    {
        $shares = $this->calculateShares((string) $payment->captured_amount, $items);
        if ($shares === []) {
            return [];
        }

        $this->payments->updatePayment($payment, ['wallet_allocation_version' => 2]);
        $rank = 0;
        $results = [];

        foreach ($items as $index => $item) {
            $share = $shares[$index];
            if (! Money::gt($share, Money::zero())) {
                continue;
            }

            if (($item['component'] ?? null) === 'shipping') {
                $this->payments->updatePayment($payment, ['shipping_allocated_amount' => $share]);

                continue;
            }
            $rank++;
            $this->allocations->recordAllocation((int) $payment->tenant_id, [
                'order_wallet_payment_id' => $payment->id,
                'order_item_id' => (int) $item['order_item_id'],
                'vendor_id' => $item['vendor_id'] ?? null,
                'allocated_amount' => $share,
                'restored_amount' => '0.00',
                'allocation_rank' => $rank,
            ]);

            $results[] = [
                'order_item_id' => (int) $item['order_item_id'],
                'vendor_id' => $item['vendor_id'] ?? null,
                'allocated_amount' => $share,
                'allocation_rank' => $rank,
            ];
        }

        return $results;
    }

    /** Recompute component amounts from the immutable purchase without recording any financial movement. */
    public function calculateShares(string $total, array $items): array
    {
        if ($items === [] && Money::gt($total, '0.00')) {
            throw WalletStateConflictException::forCode('wallet-tender-mismatch', 'wallet::app.wallet-tender-mismatch');
        }

        $lineTotal = Money::zero();
        $orderItemIds = [];
        foreach ($items as $item) {
            $component = ($item['component'] ?? null) === 'shipping' ? 'shipping' : ($item['order_item_id'] ?? null);
            if ($component === null || ! isset($item['line_amount'])
                || ! Money::isValidPositiveAmount($item['line_amount'])
                || in_array($component, $orderItemIds, true)) {
                throw new WalletInvalidAmountException;
            }
            $orderItemIds[] = $component;
            $lineTotal = Money::add($lineTotal, $item['line_amount']);
        }

        // An unexplained capture above all eligible order lines is a tender mismatch.
        if (Money::lt($lineTotal, $total)) {
            throw WalletStateConflictException::forCode('wallet-tender-mismatch', 'wallet::app.wallet-tender-mismatch');
        }

        if (! Money::gt($total, Money::zero()) || ! Money::gt($lineTotal, Money::zero())) {
            return [];
        }

        return $this->largestRemainderShares($items, $total, $lineTotal);
    }

    /**
     * Distribute `$total` across the lines by the largest-remainder method.
     *
     * Each line first receives its pro-rata share truncated to two decimals.
     * The residual cents left by truncation are then handed out one cent at a
     * time to the lines with the largest fractional remainder, breaking ties on
     * the lowest order_item_id so the outcome is reproducible for a given input.
     *
     * This keeps every line within one cent of its exact proportional share.
     * The previous "last line absorbs the whole residual" approach could push a
     * small trailing line far above its share, which then silently capped the
     * proportional refund restoration of every other line (REQ-061-012/013).
     *
     * @param  array<int, array{order_item_id: int, line_amount: string}>  $items
     * @return array<int, string> shares keyed by the same index as $items
     */
    private function largestRemainderShares(array $items, string $total, string $lineTotal): array
    {
        $shares = [];
        $remainders = [];
        $allocated = Money::zero();

        foreach ($items as $index => $item) {
            // High-precision exact share, then truncate to the money scale.
            $exact = bcdiv(bcmul($total, (string) $item['line_amount'], 10), $lineTotal, 10);
            $floor = Money::normalize($exact);

            $shares[$index] = $floor;
            $remainders[$index] = bcsub($exact, $floor, 10);
            $allocated = Money::add($allocated, $floor);
        }

        // Residual is always a whole number of cents and strictly less than the
        // line count, so this loop terminates.
        $residual = Money::sub($total, $allocated);

        $order = array_keys($items);
        usort($order, static function (int $a, int $b) use ($remainders, $items): int {
            $comparison = bccomp($remainders[$b], $remainders[$a], 10);

            return $comparison !== 0
                ? $comparison
                : (($items[$a]['order_item_id'] ?? PHP_INT_MAX) <=> ($items[$b]['order_item_id'] ?? PHP_INT_MAX));
        });

        $position = 0;
        while (Money::gt($residual, Money::zero()) && $position < count($order)) {
            $index = $order[$position];
            $shares[$index] = Money::add($shares[$index], '0.01');
            $residual = Money::sub($residual, '0.01');
            $position++;
        }

        return $shares;
    }
}
