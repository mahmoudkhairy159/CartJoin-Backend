<?php

declare(strict_types=1);

namespace Modules\Refund\App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Refund\App\Models\Refund;

/**
 * Producer-owned integration event published only after a financially
 * successful refund transaction commits. Loyalty consumes this to restore
 * redemption value and reverse earned points idempotently.
 */
final class RefundSucceeded
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Refund $refund,
    ) {}
}
