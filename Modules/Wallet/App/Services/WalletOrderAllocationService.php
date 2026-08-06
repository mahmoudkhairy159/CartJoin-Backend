<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use Modules\Wallet\App\Exceptions\WalletInvalidAmountException;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;
use Modules\Wallet\App\Models\OrderWalletPayment;
use Modules\Wallet\App\Models\OrderWalletPaymentAllocation;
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
final class WalletOrderAllocationService
{
    /**
     * @param  array<int, array{order_item_id: int, vendor_id: ?int, line_amount: string}>  $items
     * @return array<int, array{order_item_id: int, vendor_id: ?int, allocated_amount: string, allocation_rank: int}>
     */
    public function allocate(OrderWalletPayment $payment, array $items): array
    {
        if (empty($items)) {
            return [];
        }

        $total = Money::normalize((string) $payment->captured_amount);
        $lineTotal = Money::zero();
        $orderItemIds = [];
        foreach ($items as $item) {
            if (! isset($item['order_item_id'], $item['line_amount'])
                || ! Money::isValidPositiveAmount($item['line_amount'])
                || in_array((int) $item['order_item_id'], $orderItemIds, true)) {
                throw new WalletInvalidAmountException;
            }
            $orderItemIds[] = (int) $item['order_item_id'];
            $lineTotal = Money::add($lineTotal, $item['line_amount']);
        }

        // An unexplained capture above all eligible order lines is a tender mismatch.
        if (Money::lt($lineTotal, $total)) {
            throw WalletStateConflictException::forCode('wallet-tender-mismatch', 'wallet::app.wallet-tender-mismatch');
        }

        $rank = 0;
        $allocated = Money::zero();
        $results = [];
        $count = count($items);
        $position = 0;

        foreach ($items as $item) {
            $position++;
            $isLast = $position === $count;

            if ($isLast) {
                // Final eligible line absorbs the exact remainder.
                $share = Money::sub($total, $allocated);
            } else {
                // Pro-rata share to 2 decimals.
                $ratio = Money::lte($lineTotal, Money::zero())
                    ? '0'
                    : bcdiv($item['line_amount'], $lineTotal, 10);
                $share = bcmul($total, $ratio, 2);
            }

            if (Money::gt($share, Money::zero())) {
                $rank++;
                OrderWalletPaymentAllocation::query()->create([
                    'tenant_id' => (int) $payment->tenant_id,
                    'order_wallet_payment_id' => $payment->id,
                    'order_item_id' => (int) $item['order_item_id'],
                    'vendor_id' => $item['vendor_id'] ?? null,
                    'allocated_amount' => $share,
                    'restored_amount' => '0.00',
                    'allocation_rank' => $rank,
                ]);

                $allocated = Money::add($allocated, $share);
                $results[] = [
                    'order_item_id' => (int) $item['order_item_id'],
                    'vendor_id' => $item['vendor_id'] ?? null,
                    'allocated_amount' => $share,
                    'allocation_rank' => $rank,
                ];
            }
        }

        return $results;
    }
}
