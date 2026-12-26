<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Coupon\App\Contracts\CouponRepositoryInterface;
use Modules\Coupon\App\Models\Coupon;

/**
 * All tenant-scoped coupon queries live here rather than in callers, so the
 * module can adopt a global tenant scope later without a rewrite (CLAUDE.md
 * "no global tenant scope yet").
 */
class CouponRepository extends CustomBaseRepository implements CouponRepositoryInterface
{
    public function model(): string
    {
        return Coupon::class;
    }

    /**
     * Coupons carry no uploaded files.
     */
    protected function fileFields(): array
    {
        return [];
    }

    /**
     * A tenant-scoped base query with the active scope lifted, so admin and
     * tenant surfaces can see inactive coupons they own.
     */
    public function tenantQuery(int $tenantId): Builder
    {
        return Coupon::withoutActiveScope()->where('tenant_id', $tenantId);
    }

    /** @return list<string> */
    public function codesForBatch(int $tenantId, int $batchId): array
    {
        return $this->tenantQuery($tenantId)->where('coupon_batch_id', $batchId)->orderBy('id')->pluck('code')->all();
    }

    /**
     * Per-tenant code uniqueness (REQ-042-001). The same code string on a
     * different tenant is a different coupon and must be allowed.
     */
    public function codeExistsForTenant(int $tenantId, string $code, ?int $exceptId = null): bool
    {
        return $this->tenantQuery($tenantId)
            ->where('code', $code)
            ->when($exceptId !== null, fn (Builder $q) => $q->where('id', '!=', $exceptId))
            ->exists();
    }

    public function lockTenant(int $tenantId): void
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
    }

    public function lockCoupon(int $tenantId, int $couponId): ?Coupon
    {
        return $this->tenantQuery($tenantId)->whereKey($couponId)->lockForUpdate()->first();
    }

    public function lockCouponOrFail(int $tenantId, int $couponId): Coupon
    {
        return $this->tenantQuery($tenantId)->whereKey($couponId)->lockForUpdate()->firstOrFail();
    }

    public function hasRedemptions(Coupon $coupon): bool
    {
        return $coupon->redemptions()->where('tenant_id', $coupon->tenant_id)->exists();
    }

    public function restrictedProducts(int $tenantId, int $couponId): array
    {
        return DB::table('coupon_products as cp')
            ->join('coupons as c', 'c.id', '=', 'cp.coupon_id')
            ->where('c.tenant_id', $tenantId)->where('cp.coupon_id', $couponId)
            ->pluck('cp.product_id')->map(fn ($id) => (int) $id)->all();
    }

    public function restrictedCategories(int $tenantId, int $couponId): array
    {
        return DB::table('coupon_categories as cc')
            ->join('coupons as c', 'c.id', '=', 'cc.coupon_id')
            ->where('c.tenant_id', $tenantId)->where('cc.coupon_id', $couponId)
            ->pluck('cc.category_id')->map(fn ($id) => (int) $id)->all();
    }

    public function findByTenantAndCode(int $tenantId, string $code, bool $lock = false): ?Coupon
    {
        return $this->tenantQuery($tenantId)->where('code', $code)
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->first();
    }

    /**
     * Replace the product restriction set for a coupon.
     *
     * @param  int[]  $productIds
     */
    public function syncProducts(int $tenantId, int $couponId, array $productIds): void
    {
        $this->assertTenantCoupon($tenantId, $couponId);
        DB::table('coupon_products')->where('coupon_id', $couponId)->delete();

        $ownedProductIds = DB::table('products')
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $productIds)
            ->pluck('id');

        $rows = $ownedProductIds
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->map(fn (int $id) => ['coupon_id' => $couponId, 'product_id' => $id])
            ->all();

        if ($rows !== []) {
            DB::table('coupon_products')->insert($rows);
        }
    }

    /**
     * Replace the category restriction set for a coupon.
     *
     * @param  int[]  $categoryIds
     */
    public function syncCategories(int $tenantId, int $couponId, array $categoryIds): void
    {
        $this->assertTenantCoupon($tenantId, $couponId);
        DB::table('coupon_categories')->where('coupon_id', $couponId)->delete();

        $ownedCategoryIds = DB::table('categories')
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $categoryIds)
            ->pluck('id');

        $rows = $ownedCategoryIds
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->map(fn (int $id) => ['coupon_id' => $couponId, 'category_id' => $id])
            ->all();

        if ($rows !== []) {
            DB::table('coupon_categories')->insert($rows);
        }
    }

    /**
     * Atomically claim one global usage slot.
     *
     * `UPDATE ... WHERE used_count < usage_limit_global` in a single
     * statement is what makes concurrent redemption safe — documentation/
     * modules/coupon.md's "no over-redemption under concurrency" acceptance
     * criterion. Returns false when the cap was already exhausted.
     */
    public function claimUsageSlot(int $tenantId, int $couponId): bool
    {
        $affected = DB::table('coupons')
            ->where('id', $couponId)
            ->where('tenant_id', $tenantId)
            ->where(function ($q) {
                $q->whereNull('usage_limit_global')
                    ->orWhereColumn('used_count', '<', 'usage_limit_global');
            })
            ->update(['used_count' => DB::raw('used_count + 1')]);

        return $affected > 0;
    }

    /**
     * Give back a usage slot when a redemption is released. Floored at zero
     * so a double-release can never drive the counter negative.
     */
    public function releaseUsageSlot(int $tenantId, int $couponId): void
    {
        DB::table('coupons')
            ->where('id', $couponId)
            ->where('tenant_id', $tenantId)
            ->where('used_count', '>', 0)
            ->update(['used_count' => DB::raw('used_count - 1')]);
    }

    private function assertTenantCoupon(int $tenantId, int $couponId): void
    {
        abort_unless(
            DB::table('coupons')->where('tenant_id', $tenantId)->where('id', $couponId)->exists(),
            404,
            __('basemodule::app.not-found'),
        );
    }
}
