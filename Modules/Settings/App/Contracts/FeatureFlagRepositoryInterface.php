<?php

declare(strict_types=1);

namespace Modules\Settings\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface FeatureFlagRepositoryInterface
{
    public function listPage(string $search, int $perPage): LengthAwarePaginator;

    public function counts(string $search): array;
}
