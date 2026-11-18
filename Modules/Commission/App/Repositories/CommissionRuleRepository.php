<?php

declare(strict_types=1);

namespace Modules\Commission\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Commission\App\Enums\CommissionRuleStatusCode;
use Modules\Commission\App\Models\CommissionRule;
use Modules\Commission\App\Models\OrderItemCommission;

/**
 * Concrete-only per project convention (see RefundServiceProvider docblock).
 */
class CommissionRuleRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return CommissionRule::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    /**
     * All active rules for a tenant, scoped by the resolution context.
     * Used by the resolver for a single indexed read.
     *
     * @return Collection<int, CommissionRule>
     */
    public function activeCandidates(int $tenantId, ?int $vendorId, ?int $productId, ?int $categoryId): Collection
    {
        return CommissionRule::where('tenant_id', $tenantId)
            ->where('status', CommissionRuleStatusCode::ACTIVE->value)
            ->where(function (Builder $q) use ($vendorId, $productId, $categoryId): void {
                // Tenant-wide rules (no scope columns).
                $q->whereNull('vendor_id')
                    ->whereNull('category_id')
                    ->whereNull('product_id');

                if ($vendorId !== null) {
                    $q->orWhere('vendor_id', $vendorId);
                }
                if ($categoryId !== null) {
                    $q->orWhere('category_id', $categoryId);
                }
                if ($productId !== null) {
                    $q->orWhere('product_id', $productId);
                }
            })
            ->orderByDesc('priority')
            ->get();
    }

    /**
     * Lock the candidate set for the ambiguity guard at write time
     * (research.md R8 — the guard cannot be a UNIQUE because of NULLs).
     *
     * @return Collection<int, CommissionRule>
     */
    public function lockCandidatesForScope(
        int $tenantId,
        ?int $vendorId,
        ?int $productId,
        ?int $categoryId,
        int $priority,
    ): Collection {
        return CommissionRule::where('tenant_id', $tenantId)
            ->where('status', CommissionRuleStatusCode::ACTIVE->value)
            ->where('priority', $priority)
            ->where(function (Builder $q) use ($vendorId, $productId, $categoryId): void {
                $q->whereNull('vendor_id')->whereNull('category_id')->whereNull('product_id');
                if ($vendorId !== null) {
                    $q->orWhere('vendor_id', $vendorId);
                }
                if ($categoryId !== null) {
                    $q->orWhere('category_id', $categoryId);
                }
                if ($productId !== null) {
                    $q->orWhere('product_id', $productId);
                }
            })
            ->lockForUpdate()
            ->get();
    }

    public function isReferencedByCommission(int $ruleId): bool
    {
        return OrderItemCommission::where('commission_rule_id', $ruleId)->exists();
    }

    public function findForTenant(int $ruleId, int $tenantId): ?CommissionRule
    {
        return CommissionRule::where('id', $ruleId)
            ->where('tenant_id', $tenantId)
            ->with(['vendor.translations', 'product.translations', 'category.translations'])
            ->first();
    }
}
