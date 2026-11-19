<?php

declare(strict_types=1);

namespace Modules\Payment\App\Reconciliation;

interface ProviderReconciliationEvidenceInterface
{
    /** Read only. An unsupported or inconclusive lookup returns null. */
    public function lookup(ReconciliationCase $case, ?string $reference): ?ProviderObservation;
}
