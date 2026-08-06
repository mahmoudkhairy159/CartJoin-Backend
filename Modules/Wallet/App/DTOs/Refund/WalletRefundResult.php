<?php

declare(strict_types=1);

namespace Modules\Wallet\App\DTOs\Refund;

/**
 * Refund result separating restoration from destination credit (T038).
 */
final readonly class WalletRefundResult
{
    public function __construct(
        public string $restoredWalletTenderAmount,
        public string $newRefundDestinationCreditAmount,
        public array $ledgerEntryPublicIds = [],
        public array $recoveryCasePublicIds = [],
    ) {}

    public function toArray(): array
    {
        return [
            'restored_wallet_tender_amount' => $this->restoredWalletTenderAmount,
            'new_refund_destination_credit_amount' => $this->newRefundDestinationCreditAmount,
            'ledger_entry_public_ids' => $this->ledgerEntryPublicIds,
            'recovery_case_public_ids' => $this->recoveryCasePublicIds,
        ];
    }
}
