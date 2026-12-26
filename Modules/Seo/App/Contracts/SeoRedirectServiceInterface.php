<?php

declare(strict_types=1);

namespace Modules\Seo\App\Contracts;

interface SeoRedirectServiceInterface
{
    public function bulk(int $tenantId, array $ids, string $action): int;

    public function import(int $tenantId, array $rows, bool $dryRun): array;

    public function export(int $tenantId): iterable;
}
