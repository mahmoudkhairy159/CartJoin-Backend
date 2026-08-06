<?php

declare(strict_types=1);

namespace Modules\Wallet\App\DTOs\Ledger;

/**
 * Command DTO for reversing an existing ledger entry with a compensating
 * entry linked via reversal_of_entry_id (T036).
 */
final readonly class ReverseWalletEntryData
{
    public function __construct(
        public int $tenantId,
        public int $entryId,
        public string $idempotencyKey,
        public string $sourceEventKey,
        public string $payloadHash,
        public ?string $actorType = null,
        public ?int $actorId = null,
        public ?string $reasonCode = null,
        public ?string $description = null,
        public ?string $correlationId = null,
    ) {}
}
