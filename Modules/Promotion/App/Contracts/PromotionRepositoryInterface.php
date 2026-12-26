<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Promotion\App\Models\Promotion;

interface PromotionRepositoryInterface extends CrudRepositoryInterface
{
    public function findOneByIdForTenant(int $id, int $tenantId): ?Promotion;

    public function findOneByIdForTenantForUpdate(int $id, int $tenantId): ?Promotion;

    public function findOverlappingActive(
        int $tenantId,
        int $priority,
        ?\DateTimeInterface $startsAt,
        ?\DateTimeInterface $endsAt,
        bool $candidateIsStackable = false,
    ): Builder;

    public function activeAt(int $tenantId, \DateTimeInterface $evaluatedAt): ?Promotion;
}
