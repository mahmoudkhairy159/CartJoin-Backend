<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Promotion\App\Enums\PromotionStatus;
use Modules\Promotion\App\Models\Promotion;

class PromotionRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return Promotion::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function tenantQuery(int $tenantId): Builder
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId);
    }

    public function findOneByIdForTenant(int $id, int $tenantId): ?Promotion
    {
        return $this->tenantQuery($tenantId)->where('id', $id)->first();
    }

    /**
     * Find active promotions for the tenant that overlap a given date window
     * and share the given priority, for overlap validation.
     */
    public function findOverlappingActive(
        int $tenantId,
        int $priority,
        \DateTimeInterface $startsAt,
        \DateTimeInterface $endsAt,
    ): Builder {
        return $this->model->newQuery()
            ->where('tenant_id', $tenantId)
            ->where('status', PromotionStatus::ACTIVE)
            ->where('priority', $priority)
            ->where('is_stackable', 0)
            ->where(function (Builder $q) use ($startsAt, $endsAt): void {
                $q->where(function (Builder $inner) use ($startsAt, $endsAt): void {
                    $inner->where('starts_at', '<=', $endsAt)
                        ->where('ends_at', '>=', $startsAt);
                });
            });
    }
}
