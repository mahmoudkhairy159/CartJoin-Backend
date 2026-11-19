<?php

declare(strict_types=1);

namespace Modules\Payment\App\Reconciliation;

final readonly class CaseCheckResult
{
    public function __construct(public string $state, public string $reason) {}
}
