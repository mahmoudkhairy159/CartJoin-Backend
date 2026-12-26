<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

use Modules\User\App\Models\User;

interface CohortAcquisitionRepositoryInterface
{
    public function counts(?int $tenantId, string $from, string $end, string $asOf): array;

    public function registration(User $user): void;

    public function relationship(int $tenantId, int $userId): void;
}
