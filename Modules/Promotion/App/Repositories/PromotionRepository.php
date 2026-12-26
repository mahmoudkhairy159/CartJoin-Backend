<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Promotion\App\Contracts\PromotionRepositoryInterface;
use Modules\Promotion\App\Enums\PromotionStatus;
use Modules\Promotion\App\Models\Promotion;

class PromotionRepository extends CustomBaseRepository implements PromotionRepositoryInterface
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
     * Same as findOneByIdForTenant(), but takes a row-level write lock so a
     * concurrent activation of the same promotion serializes behind us
     * (REQ-046-002's race edge case). Must be called inside a transaction.
     */
    public function findOneByIdForTenantForUpdate(int $id, int $tenantId): ?Promotion
    {
        return $this->tenantQuery($tenantId)->where('id', $id)->lockForUpdate()->first();
    }

    /**
     * Find active promotions for the tenant that overlap a given date window
     * and share the given priority, for overlap validation.
     *
     * REQ-046-002 conflicts when *either* promotion is exclusive, so when the
     * promotion being activated is itself non-stackable every overlapping
     * active sibling is a conflict; when it is stackable only non-stackable
     * siblings are. A null `starts_at`/`ends_at` means "open ended" on that
     * side and must still be treated as overlapping — filtering on the raw
     * column would silently skip always-on promotions.
     */
    public function findOverlappingActive(
        int $tenantId,
        int $priority,
        ?\DateTimeInterface $startsAt,
        ?\DateTimeInterface $endsAt,
        bool $candidateIsStackable = false,
    ): Builder {
        $query = $this->model->newQuery()
            ->where('tenant_id', $tenantId)
            ->where('status', PromotionStatus::ACTIVE)
            ->where('priority', $priority);

        if ($candidateIsStackable) {
            $query->where('is_stackable', 0);
        }

        // Overlap test, null-safe on both sides:
        //   other.starts_at <= candidate.ends_at AND other.ends_at >= candidate.starts_at
        return $query->where(function (Builder $q) use ($startsAt, $endsAt): void {
            $q->where(function (Builder $inner) use ($endsAt): void {
                if ($endsAt === null) {
                    return; // candidate never ends → no upper bound to test
                }
                $inner->whereNull('starts_at')->orWhere('starts_at', '<=', $endsAt);
            })->where(function (Builder $inner) use ($startsAt): void {
                if ($startsAt === null) {
                    return; // candidate has always started → no lower bound to test
                }
                $inner->whereNull('ends_at')->orWhere('ends_at', '>=', $startsAt);
            });
        });
    }

    public function activeAt(int $tenantId, \DateTimeInterface $evaluatedAt): ?Promotion
    {
        return $this->tenantQuery($tenantId)
            ->where('status', PromotionStatus::ACTIVE)
            // A broken relationship must not widen a restricted offer to all products.
            ->whereNotExists(fn ($rules) => $rules->selectRaw('1')->from('promotion_rules')
                ->whereColumn('promotion_id', 'promotions.id')->where('tenant_id', '!=', $tenantId))
            // starts_at/ends_at are nullable: a null bound means "open ended"
            // on that side, so an always-on promotion must still resolve.
            ->where(function (Builder $q) use ($evaluatedAt): void {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', $evaluatedAt);
            })
            ->where(function (Builder $q) use ($evaluatedAt): void {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', $evaluatedAt);
            })
            // id is the tiebreak so two promotions at the same priority resolve
            // deterministically (newest wins) instead of by storage order.
            ->orderByDesc('priority')
            ->orderByDesc('id')
            ->with([
                'rules' => fn ($rules) => $rules->where('tenant_id', $tenantId),
                'rewards' => fn ($rewards) => $rewards->where('tenant_id', $tenantId)->orderBy('id')->limit(1),
            ])
            ->first();
    }

    public function replaceRules(Promotion $promotion, array $rows, bool $replace = true): void
    {
        $this->writeChildren($promotion, $promotion->rules(), $rows, $replace);
    }

    public function replaceRewards(Promotion $promotion, array $rows, bool $replace = true): void
    {
        $this->writeChildren($promotion, $promotion->rewards(), $rows, $replace);
    }

    private function writeChildren(Promotion $promotion, HasMany $relation, array $rows, bool $replace): void
    {
        if ($replace) {
            $relation->delete();
        }
        foreach ($rows as $row) {
            if (! $relation->create(['tenant_id' => $promotion->tenant_id] + $row)->exists) {
                throw new \RuntimeException('Unable to save the promotion rule or reward.');
            }
        }
    }

    public function removeWithChildren(Promotion $promotion): void
    {
        $promotion->rules()->delete();
        $promotion->rewards()->delete();
        if (! $promotion->delete()) {
            throw new \RuntimeException('Unable to remove the promotion.');
        }
    }

    public function updatePromotion(Promotion $promotion, array $changes): void
    {
        $this->updateStoredModel($promotion, $changes);
    }
}
