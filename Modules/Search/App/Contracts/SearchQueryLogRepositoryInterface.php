<?php

declare(strict_types=1);

namespace Modules\Search\App\Contracts;

use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;

interface SearchQueryLogRepositoryInterface extends CrudRepositoryInterface
{
    public function recordClick(int $tenantId, string $eventId, int $productId, int $position): void;

    public function analytics(?int $tenantId, array $filters): array;
}
