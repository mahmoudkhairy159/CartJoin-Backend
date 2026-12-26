<?php

declare(strict_types=1);

namespace Modules\Commission\App\Repositories;

use App\Support\ApiPagination;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Commission\App\Contracts\CommissionRuleRepositoryInterface;
use Modules\Commission\App\Enums\CommissionRuleStatusCode;
use Modules\Commission\App\Models\CommissionRule;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;

class CommissionRuleRepository extends CustomBaseRepository implements CommissionRuleRepositoryInterface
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
    public function activeCandidates(
        int $tenantId,
        ?int $vendorId,
        ?int $productId,
        ?int $categoryId,
        ?int $currencyId = null,
        ?DateTimeInterface $asOf = null,
    ): Collection {
        $at = ($asOf === null ? CarbonImmutable::now('UTC') : CarbonImmutable::instance($asOf)->utc())->toDateTimeString();

        return CommissionRule::where('tenant_id', $tenantId)
            ->where('status', CommissionRuleStatusCode::ACTIVE->value)
            ->where(function (Builder $query) use ($currencyId): void {
                $query->whereNull('currency_id');
                if ($currencyId !== null) {
                    $query->orWhere('currency_id', $currencyId);
                }
            })
            ->where(function (Builder $query) use ($at): void {
                $query->where('effective_from', '<=', $at)
                    ->orWhere(fn (Builder $implicit) => $implicit->whereNull('effective_from')
                        ->where(fn (Builder $creation) => $creation->whereNull('created_at')->orWhere('created_at', '<=', $at)));
            })
            ->where(fn (Builder $query) => $query->whereNull('effective_until')->orWhere('effective_until', '>', $at))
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

    public function lockTenantForWrites(int $tenantId): void
    {
        // A missing scope has no row to lock. Serialize all writers on the tenant.
        abort_if(DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->value('id') === null, 404);
    }

    public function activeConflict(int $tenantId, array $attributes, ?int $exceptId, ?DateTimeInterface $startsAt): ?int
    {
        $id = CommissionRule::where('tenant_id', $tenantId)
            ->where('status', CommissionRuleStatusCode::ACTIVE->value)
            ->where('priority', $attributes['priority'])
            ->where('vendor_id', $attributes['vendor_id'])
            ->where('product_id', $attributes['product_id'])
            ->where('category_id', $attributes['category_id'])
            ->where('currency_id', $attributes['currency_id'])
            ->when($startsAt !== null, fn (Builder $query) => $query
                ->where(fn (Builder $end) => $end->whereNull('effective_until')->orWhere('effective_until', '>', $startsAt)))
            ->when($attributes['effective_until'] !== null, fn (Builder $query) => $query
                ->where(fn (Builder $start) => $start->where('effective_from', '<', $attributes['effective_until'])
                    ->orWhere(fn (Builder $implicit) => $implicit->whereNull('effective_from')
                        ->where(fn (Builder $creation) => $creation->whereNull('created_at')->orWhere('created_at', '<', $attributes['effective_until'])))))
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->lockForUpdate()
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    public function isReferencedByCommission(int $tenantId, int $ruleId): bool
    {
        return OrderItemCommission::where('tenant_id', $tenantId)->where('commission_rule_id', $ruleId)->exists();
    }

    public function findForTenant(int $ruleId, int $tenantId): ?CommissionRule
    {
        return $this->ruleDetails($tenantId)
            ->whereKey($ruleId)
            ->first();
    }

    public function listForTenant(int $tenantId, array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->ruleDetails($tenantId)
            ->filter($filters)
            ->orderByDesc('priority')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(ApiPagination::limit($perPage));
    }

    private function ruleDetails(int $tenantId): Builder
    {
        $successor = DB::table('commission_rules as successors')
            ->selectRaw('1')
            ->whereColumn('successors.tenant_id', 'commission_rules.tenant_id')
            ->whereColumn('successors.replaces_rule_id', 'commission_rules.id')
            ->limit(1);

        return CommissionRule::where('tenant_id', $tenantId)
            ->addSelect(['has_successor' => $successor])
            ->with([
                'vendor.translations',
                'product.translations',
                'category.translations',
                'vendor.tenantVendors' => fn ($query) => $query
                    ->where('tenant_id', $tenantId)
                    ->select('id', 'vendor_id'),
            ]);
    }

    public function createRule(int $tenantId, ?int $replacesId, array $terms): CommissionRule
    {
        return CommissionRule::create(['tenant_id' => $tenantId, 'replaces_rule_id' => $replacesId] + $terms);
    }

    public function updateRule(CommissionRule $rule, array $terms): void
    {
        $rule->update($terms);
    }

    public function reload(CommissionRule $rule): CommissionRule
    {
        return CommissionRule::query()->where('tenant_id', $rule->tenant_id)->findOrFail($rule->id);
    }

    public function deleteRule(CommissionRule $rule): void
    {
        $rule->delete();
    }

    public function currencyExists(int $currencyId): bool
    {
        return DB::table('currencies')->where('id', $currencyId)->exists();
    }

    public function vendorLinked(int $tenantId, int $vendorId): bool
    {
        return DB::table('tenant_vendors')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)->exists();
    }

    public function ownsProduct(int $tenantId, int $productId): bool
    {
        return DB::table('products')->where('id', $productId)->where('tenant_id', $tenantId)->exists();
    }

    public function ownsCategory(int $tenantId, int $categoryId): bool
    {
        return DB::table('categories')->where('id', $categoryId)->where('tenant_id', $tenantId)->exists();
    }

    public function approvedContract(int $tenantId, int $vendorId): ?TenantVendor
    {
        return TenantVendor::where('tenant_id', $tenantId)->where('vendor_id', $vendorId)
            ->where('status', TenantVendorStatus::APPROVED->value)->first();
    }
}
