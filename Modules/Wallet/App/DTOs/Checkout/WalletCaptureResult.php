<?php

declare(strict_types=1);

namespace Modules\Wallet\App\DTOs\Checkout;

/**
 * Capture result — posted debit + allocations (T037).
 */
final readonly class WalletCaptureResult
{
    public function __construct(
        public string $paymentPublicId,
        public string $capturedAmount,
        public string $ledgerEntryPublicId,
        public string $postedBalance,
        public string $heldBalance,
        public array $allocations = [],
        public string $shippingAllocatedAmount = '0.00',
    ) {}

    public function toArray(): array
    {
        return [
            'payment_public_id' => $this->paymentPublicId,
            'captured_amount' => $this->capturedAmount,
            'ledger_entry_public_id' => $this->ledgerEntryPublicId,
            'posted_balance' => $this->postedBalance,
            'held_balance' => $this->heldBalance,
            'allocations' => $this->allocations,
            'shipping_allocated_amount' => $this->shippingAllocatedAmount,
        ];
    }
}
