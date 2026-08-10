<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

/**
 * Base loyalty domain event. Each carries tenant id, account reference, source
 * event key, occurred time, and safe metadata. Dependent queued work dispatches
 * after commit.
 */
abstract class LoyaltyEvent
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly int $tenantId,
        public readonly ?string $accountPublicId,
        public readonly ?string $sourceEventKey,
        public readonly Carbon $occurredAt,
        public readonly array $metadata = [],
    ) {}
}
