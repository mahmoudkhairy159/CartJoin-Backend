<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Wallet refund restoration/destination credit applied (T095).
 * Privacy-safe: carries only refund/ledger public ids and amount facts.
 */
final class WalletRefundApplied
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $refundId,
        public readonly string $restoredAmount,
        public readonly string $destinationCreditAmount,
        public readonly array $ledgerEntryPublicIds = [],
        public readonly array $recoveryCasePublicIds = [],
    ) {}
}
