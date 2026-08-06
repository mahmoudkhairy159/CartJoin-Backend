<?php

declare(strict_types=1);

namespace Modules\Wallet\App\DTOs\Ledger;

use Modules\Wallet\App\Enums\WalletLedgerEntryType;

/**
 * Command DTO for posting a debit (T036). All context is trusted/resolved.
 */
final readonly class DebitWalletData
{
    public function __construct(
        public int $tenantId,
        public int $walletAccountId,
        public int $currencyId,
        public string $amount,
        public WalletLedgerEntryType $entryType,
        public string $idempotencyKey,
        public string $sourceEventKey,
        public string $payloadHash,
        public ?string $actorType = null,
        public ?int $actorId = null,
        public ?string $reasonCode = null,
        public ?string $description = null,
        public ?string $sourceType = null,
        public ?int $sourceId = null,
        public ?string $sourceLineKey = null,
        public ?int $reversalOfEntryId = null,
        public ?array $metadata = null,
        public ?string $correlationId = null,
        /** Checkout capture may consume the hold that already reserved this amount. */
        public bool $mayConsumeHeldBalance = false,
    ) {}
}
