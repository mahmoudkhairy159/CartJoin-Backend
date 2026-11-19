<?php

declare(strict_types=1);

namespace Modules\Reports\App\Contracts;

use Modules\Reports\App\DTOs\ProfitSnapshotIdentity;

interface ProfitSnapshotRefreshRepositoryInterface
{
    public function page(int $afterId): array;

    public function matching(ProfitSnapshotIdentity $identity): ?ProfitSnapshotIdentity;

    public function validScope(?int $tenantId, ?int $vendorId): bool;

    public function artifactProfitVersion(string $jobId): int|false|null;

    public function replaceOriginalData(ProfitSnapshotIdentity $identity, array $data): void;
}
