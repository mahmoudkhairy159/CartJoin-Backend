<?php

declare(strict_types=1);

namespace Modules\Reports\App\Contracts;

use Modules\Reports\App\DTOs\ProfitSnapshotIdentity;

interface ProfitSnapshotRefreshInterface
{
    public function queueLegacy(): int;

    public function refresh(ProfitSnapshotIdentity $identity): void;
}
