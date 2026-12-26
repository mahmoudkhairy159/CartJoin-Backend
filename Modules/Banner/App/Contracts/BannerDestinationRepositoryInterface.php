<?php

declare(strict_types=1);

namespace Modules\Banner\App\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Modules\Banner\App\Enums\BannerDestinationType;

interface BannerDestinationRepositoryInterface
{
    public function options(int $tenantId, BannerDestinationType $type, ?string $search, ?int $id): Collection;

    public function findPublished(int $tenantId, BannerDestinationType $type, int $id): ?Model;
}
