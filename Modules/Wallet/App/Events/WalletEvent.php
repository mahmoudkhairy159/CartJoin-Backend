<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

/**
 * Base Wallet event (T081). Carries tenant/account/source/timestamp/metadata.
 * Event payloads use IDs and stable facts, not serialized sensitive notes.
 */
abstract class WalletEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $tenantId,
        public readonly ?string $accountPublicId,
        public readonly ?string $sourceEventKey,
        public readonly Carbon $occurredAt,
        public readonly array $metadata = [],
    ) {}
}
