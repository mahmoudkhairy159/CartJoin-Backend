<?php

declare(strict_types=1);

namespace Modules\Payment\App\Reconciliation;

interface CaseCheck
{
    public function check(ReconciliationCase $case, ?int $eventId, ?string $reference): CaseCheckResult;
}
