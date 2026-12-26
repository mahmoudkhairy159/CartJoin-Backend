<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Promotion\App\Contracts\PromotionServiceInterface;
use Modules\Promotion\App\Enums\PromotionStatus;
use Modules\Promotion\App\Exceptions\PromotionActivationException;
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

            $data = array_merge($data, $this->createdByStamp());

            $promotion = $this->promotionRepository->createOne($data);

            // CustomBaseRepository swallows write failures and returns false;
            // surface that instead of fatalling on ->rules() below.
            if (! $promotion instanceof Promotion) {
                throw new \RuntimeException(__('basemodule::app.create-failed'));
            }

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
            throw new \Illuminate\Database\Eloquent\ModelNotFoundException(__('promotion::app.promotions.not-found'));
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

            if ($data !== [] && ! $this->promotionRepository->updateOne($data, $id)) {
                throw new \RuntimeException(__('basemodule::app.update-failed'));
            }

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
            // Lock the target row first: two concurrent activations of the same
            // promotion, and of two different drafts, both serialize here rather
            // than racing between the overlap check and the status write.
            $promotion = $this->promotionRepository->findOneByIdForTenantForUpdate(
                $id,
                $this->resolvedTenantId(),
            );

            if (! $promotion) {
                throw new \Illuminate\Database\Eloquent\ModelNotFoundException(__('promotion::app.promotions.not-found'));
            }

            if ($promotion->status !== PromotionStatus::DRAFT) {
                throw new PromotionActivationException;
            }

            // A null bound stays null: an always-on promotion overlaps everything
            // on that side, which findOverlappingActive() handles explicitly.
            $conflicting = $this->promotionRepository
                ->findOverlappingActive(
                    (int) $promotion->tenant_id,
                    (int) $promotion->priority,
                    $promotion->starts_at,
                    $promotion->ends_at,
                    candidateIsStackable: (bool) $promotion->is_stackable,
                )
                ->where('id', '!=', $promotion->id)
                ->lockForUpdate()
                ->get();

            if ($conflicting->isNotEmpty()) {
                throw new PromotionOverlapException($conflicting->first());
            }

            if (! $this->promotionRepository->updateOne(
                ['status' => PromotionStatus::ACTIVE],
                $promotion->id,
            )) {
                throw new \RuntimeException(__('basemodule::app.update-failed'));
            }

            return $promotion->fresh(['rules', 'rewards']);
        });
    }

    /**
     * Record a redemption for an applied promotion (REQ-046-006).
     *
     * Keyed on (tenant, promotion, order) when an order is supplied so a
     * retried or replayed order confirmation cannot double-count a discount.
     */
    public function recordRedemption(array $data): PromotionRedemption
    {
        $orderId = $data['order_id'] ?? null;

        if ($orderId === null) {
            return $this->redemptionRepository->createOne($data);
        }

        return PromotionRedemption::firstOrCreate(
            [
                'tenant_id' => $data['tenant_id'] ?? null,
                'promotion_id' => $data['promotion_id'] ?? null,
                'order_id' => $orderId,
            ],
            $data,
        );
    }

    /**
     * Resolve the tenant_id of the authenticated Tenant Admin.
     *
     * The tenant-api guard authenticates a TenantAdmin, so the guard's own id
     * is the *admin* id — the tenant is on its `tenant_id` column. Reading
     * `->id()` here silently stamped/scoped rows with an admin id, which only
     * looked correct while the two happened to coincide.
     */
    private function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    /**
     * Attribute the promotion to the acting Tenant Admin via the existing
     * nullable created_by morph.
     *
     * @return array<string, mixed>
     */
    private function createdByStamp(): array
    {
        $actor = Auth::guard('tenant-api')->user();

        if ($actor === null) {
            return [];
        }

        return [
            'created_by_id' => $actor->getKey(),
            'created_by_type' => $actor->getMorphClass(),
        ];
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
