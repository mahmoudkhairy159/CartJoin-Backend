<?php

declare(strict_types=1);

namespace Modules\Wallet\App\DTOs\Lifecycle;

/**
 * Account lifecycle status command (freeze/unfreeze/close) (T038).
 */
final readonly class WalletAccountStatusCommand
{
    public function __construct(
        public int $tenantId,
        public string $accountPublicId,
        public string $reasonCode,
        public ?string $note = null,
        public ?string $actorType = null,
        public ?int $actorId = null,
        public bool $compliance = false,
    ) {}
}
