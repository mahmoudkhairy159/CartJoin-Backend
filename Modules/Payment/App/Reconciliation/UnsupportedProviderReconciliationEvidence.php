<?php

declare(strict_types=1);

namespace Modules\Payment\App\Reconciliation;

final class UnsupportedProviderReconciliationEvidence implements ProviderReconciliationEvidenceInterface
{
    public function lookup(ReconciliationCase $case, ?string $reference): ?ProviderObservation
    {
        return null;
    }
}
