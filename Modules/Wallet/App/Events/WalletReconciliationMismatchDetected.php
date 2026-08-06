<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Reconciliation detected a mismatch (T134). Carries only public ids and
 * evidence facts — never financial-row corrections.
 */
final class WalletReconciliationMismatchDetected
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $tenantId,
        public readonly string $casePublicId,
        public readonly int $caseType,
        public readonly ?string $expectedAmount,
        public readonly ?string $actualAmount,
    ) {}
}
