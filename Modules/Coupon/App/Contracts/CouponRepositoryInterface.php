<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Contracts;

use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Coupon\App\Models\Coupon;

interface CouponRepositoryInterface extends CrudRepositoryInterface
{
    public function codesForBatch(int $tenantId, int $batchId): array;

    public function codeExistsForTenant(int $tenantId, string $code, ?int $exceptId = null): bool;

    public function lockTenant(int $tenantId): void;

    public function lockCoupon(int $tenantId, int $couponId): ?Coupon;

    public function lockCouponOrFail(int $tenantId, int $couponId): Coupon;

    public function hasRedemptions(Coupon $coupon): bool;

    public function restrictedProducts(int $tenantId, int $couponId): array;

    public function restrictedCategories(int $tenantId, int $couponId): array;

    public function findByTenantAndCode(int $tenantId, string $code, bool $lock = false): ?Coupon;

    public function syncProducts(int $tenantId, int $couponId, array $productIds): void;

    public function syncCategories(int $tenantId, int $couponId, array $categoryIds): void;

    public function claimUsageSlot(int $tenantId, int $couponId): bool;

    public function releaseUsageSlot(int $tenantId, int $couponId): void;
}
