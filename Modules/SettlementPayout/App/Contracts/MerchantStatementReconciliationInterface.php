<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Illuminate\Support\Collection;
use Modules\SettlementPayout\App\Models\Settlement;

interface MerchantStatementReconciliationInterface
{
    /** Called only by the successful v2 financial generation producer. */
    public function recordGenerated(Settlement $statement, array $sourceManifest): void;

    public function matchesSourceManifest(Settlement $statement, Collection $lines): bool;

    public function reconcile(int $tenantId, int $statementId): bool;

    public function queuePending(): int;
}
