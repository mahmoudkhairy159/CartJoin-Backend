<?php

declare(strict_types=1);

namespace Modules\Seo\App\Contracts;

use Illuminate\Support\Carbon;

interface SeoRedirectMissRepositoryInterface
{
    public function record(int $tenantId, string $path, Carbon $now): void;

    public function recent(int $tenantId): array;
}
