<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Promotion\App\Contracts\PromotionServiceInterface;
use Modules\Promotion\App\Enums\PromotionStatus;
use Modules\Promotion\App\Exceptions\PromotionOverlapException;
use Modules\Promotion\App\Models\Promotion;
use Modules\Promotion\App\Models\PromotionRedemption;
use Modules\Promotion\App\Repositories\PromotionRedemptionRepository;
use Modules\Promotion\App\Repositories\PromotionRepository;

class PromotionService extends BaseService implements PromotionServiceInterface
{
    public function __construct(
        private readonly PromotionRepository $promotionRepository,
        private readonly PromotionRedemptionRepository $redemptionRepository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->promotionRepository;
    }

    /**
     * Create a promotion with its nested rules and rewards in a single transaction.
     */
    public function createOne(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            $tenantId = $this->resolvedTenantId();
            $data['tenant_id'] = $tenantId;
            $rules = $data['rules'] ?? [];
            $rewards = $data['rewards'] ?? [];
            unset($data['rules'], $data['rewards']);

            /** @var Promotion $promotion */
            $promotion = $this->promotionRepository->createOne($data);

            $this->createNested($promotion->rules(), $rules, $tenantId);
            $this->createNested($promotion->rewards(), $rewards, $tenantId);

            return $promotion->load(['rules', 'rewards']);
        });
    }

    /**
     * Find a promotion scoped to the current tenant.
     */
    public function findOneById(int $id, array $with = [], array $selected = [], array $withCount = []): Model
    {
        $promotion = $this->promotionRepository->findOneByIdForTenant(
            $id,
            $this->resolvedTenantId(),
        );

        if (! $promotion) {
            throw new \Exception(__('promotion::app.promotions.not-found'));
        }

        return $promotion->loadMissing($with);
    }

    /**
     * Update a promotion and sync its rules/rewards in a single transaction.
     */
    public function updateOne(array $data, int $id): bool
    {
        return DB::transaction(function () use ($data, $id) {
            $promotion = $this->findOneById($id);
            $tenantId = (int) $promotion->tenant_id;

            $rules = $data['rules'] ?? null;
            $rewards = $data['rewards'] ?? null;
            unset($data['rules'], $data['rewards']);

            // Never allow tenant_id to be changed via the request body.
            unset($data['tenant_id']);

            $this->promotionRepository->updateOne($data, $id);

            if ($rules !== null) {
                $promotion->rules()->delete();
                $this->createNested($promotion->rules(), $rules, $tenantId);
            }

            if ($rewards !== null) {
                $promotion->rewards()->delete();
                $this->createNested($promotion->rewards(), $rewards, $tenantId);
            }

            return true;
        });
    }

    public function deleteOne(int $id): bool
    {
        $promotion = $this->findOneById($id);

        return DB::transaction(function () use ($promotion) {
            $promotion->rules()->delete();
            $promotion->rewards()->delete();
            $promotion->delete();

            return true;
        });
    }

    public function activate(int $id): Promotion
    {
        return DB::transaction(function () use ($id) {
            $promotion = $this->findOneById($id);

            if ($promotion->status !== PromotionStatus::DRAFT) {
                throw new \Exception(__('promotion::app.promotions.activate-invalid-status'));
            }

            $startsAt = $promotion->starts_at ?? now()->startOfDay();
            $endsAt = $promotion->ends_at ?? now()->addYear()->endOfDay();

            // Lock candidate conflicting rows and check for overlap.
            $conflicting = $this->promotionRepository
                ->findOverlappingActive(
                    $promotion->tenant_id,
                    $promotion->priority,
                    $startsAt,
                    $endsAt,
                )
                ->lockForUpdate()
                ->where('id', '!=', $promotion->id)
                ->get();

            if ($conflicting->isNotEmpty()) {
                throw new PromotionOverlapException($conflicting->first());
            }

            $this->promotionRepository->updateOne(
                ['status' => PromotionStatus::ACTIVE],
                $promotion->id,
            );

            return $promotion->fresh();
        });
    }

    public function recordRedemption(array $data): PromotionRedemption
    {
        return $this->redemptionRepository->createOne($data);
    }

    /**
     * Resolve the tenant_id from the authenticated tenant-api guard.
     */
    private function resolvedTenantId(): int
    {
        return (int) Auth::guard('tenant-api')->id();
    }

    /**
     * Create nested rules/rewards, stamping tenant_id on each row (the child
     * tables have a NOT NULL tenant_id constraint and no auto-fill).
     *
     * @param  iterable<int, array<string, mixed>>  $rows
     */
    private function createNested(HasMany $relation, iterable $rows, int $tenantId): void
    {
        foreach ($rows as $row) {
            $relation->create(array_merge($row, ['tenant_id' => $tenantId]));
        }
    }
}
