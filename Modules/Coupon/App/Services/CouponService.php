<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Coupon\App\Contracts\CouponServiceInterface;
use Modules\Coupon\App\Exports\CouponsExport;
use Modules\Coupon\App\Repositories\CouponRedemptionRepository;
use Modules\Coupon\App\Repositories\CouponRepository;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * REQ-042-001 — coupon CRUD with per-tenant code uniqueness and
 * product/category restriction management.
 *
 * Tenant identity is stamped from the authenticated guard on scoped
 * surfaces and can never be supplied or changed from the request body
 * (constitution Principle I) — the same shape FlashSaleService uses.
 */
class CouponService extends BaseService implements CouponServiceInterface
{
    public function __construct(
        private readonly CouponRepository $couponRepository,
        private readonly CouponRedemptionRepository $redemptionRepository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->couponRepository;
    }

    public function createOne(array $data): Model
    {
        $data = $this->normalizeCode($data);
        $tenantId = null;

        if (! $this->currentGuardIsAdmin()) {
            // Tenant surface: strip any client-supplied tenant_id and stamp
            // from the authenticated guard.
            unset($data['tenant_id']);

            $tenantId = $this->resolvedTenantId();
            if ($tenantId === null) {
                throw new Exception(__('basemodule::app.unauthenticated'));
            }

            $data['tenant_id'] = $tenantId;
        }

        $this->assertCodeIsAvailable((int) $data['tenant_id'], (string) $data['code']);

        [$data, $productIds, $categoryIds] = $this->extractRestrictions($data);

        return DB::transaction(function () use ($data, $productIds, $categoryIds, $tenantId) {
            if ($tenantId !== null) {
                app(FeaturePolicyServiceInterface::class)->assertAvailable($tenantId, 'tenant.coupons.create');
            }

            $coupon = parent::createOne($data);

            $this->syncRestrictions((int) $coupon->tenant_id, (int) $coupon->id, $productIds, $categoryIds);

            return $coupon;
        });
    }

    public function updateOne(array $data, int $id): bool
    {
        $data = $this->normalizeCode($data);

        // Tenant identity must never change after creation on scoped guards
        // (anti-takeover). Admin may reassign it for cross-tenant management.
        if (! $this->currentGuardIsAdmin()) {
            unset($data['tenant_id']);
        }

        $coupon = $this->findOneById($id);
        $tenantId = (int) ($data['tenant_id'] ?? $coupon->tenant_id);

        if (isset($data['code'])) {
            $this->assertCodeIsAvailable($tenantId, (string) $data['code'], $id);
        }

        [$data, $productIds, $categoryIds] = $this->extractRestrictions($data);

        return DB::transaction(function () use ($data, $id, $productIds, $categoryIds, $tenantId) {
            $updated = parent::updateOne($data, $id);

            // Only touch the pivots when the caller actually sent them —
            // omitting the key leaves the existing restrictions alone.
            if ($productIds !== null || $categoryIds !== null) {
                $this->syncRestrictions($tenantId, $id, $productIds, $categoryIds);
            }

            return $updated;
        });
    }

    /**
     * A coupon that has been redeemed is financial history — deleting it
     * would orphan the redemption records that Commission and Refund read.
     * documentation/modules/coupon.md: "not allowed if redemptions exist".
     */
    public function deleteOne(int $id): bool
    {
        $coupon = $this->findOneById($id);

        if ($coupon->redemptions()->exists()) {
            throw new Exception(__('coupon::app.coupons.has-redemptions'));
        }

        return parent::deleteOne($id);
    }

    /**
     * Spreadsheet export of coupons and their redemption performance —
     * documented in documentation/modules/coupon.md's endpoint list and KPI
     * section, but never built until now.
     */
    public function export(array $filters = [], int $chunkSize = 1000): BinaryFileResponse|array
    {
        try {
            if ($this->couponRepository->countForExport($filters) === 0) {
                return [
                    'success' => false,
                    'message' => __('coupon::app.export.no-coupons-found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            return Excel::download(
                new CouponsExport($filters, $chunkSize),
                'coupons_export_'.now()->format('Y_m_d_H_i_s').'.xlsx',
                \Maatwebsite\Excel\Excel::XLSX,
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            );
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('coupon::app.export.failed'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    public function getRedemptions(int $couponId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->redemptionRepository
            ->historyQuery($couponId, $filters)
            ->with(['user', 'order'])
            ->paginate($perPage);
    }

    // ---------------------------------------------------------------------
    // Internals
    // ---------------------------------------------------------------------

    /**
     * Codes are matched case-insensitively by customers but stored in one
     * canonical form, so `save10` and `SAVE10` cannot coexist in a tenant.
     */
    private function normalizeCode(array $data): array
    {
        if (isset($data['code'])) {
            $data['code'] = strtoupper(trim((string) $data['code']));
        }

        return $data;
    }

    /**
     * @throws Exception when the code is already taken within the tenant
     */
    private function assertCodeIsAvailable(int $tenantId, string $code, ?int $exceptId = null): void
    {
        if ($this->couponRepository->codeExistsForTenant($tenantId, $code, $exceptId)) {
            throw new Exception(__('coupon::app.coupons.code-already-taken', ['code' => $code]));
        }
    }

    /**
     * Pull the restriction arrays out of the payload — they are pivot rows,
     * not columns on `coupons`, so they must not reach the model's fill().
     *
     * @return array{0: array, 1: ?array, 2: ?array}
     */
    private function extractRestrictions(array $data): array
    {
        $productIds = array_key_exists('product_ids', $data) ? (array) $data['product_ids'] : null;
        $categoryIds = array_key_exists('category_ids', $data) ? (array) $data['category_ids'] : null;

        unset($data['product_ids'], $data['category_ids']);

        return [$data, $productIds, $categoryIds];
    }

    private function syncRestrictions(int $tenantId, int $couponId, ?array $productIds, ?array $categoryIds): void
    {
        if ($productIds !== null) {
            $this->couponRepository->syncProducts($tenantId, $couponId, $productIds);
        }

        if ($categoryIds !== null) {
            $this->couponRepository->syncCategories($tenantId, $couponId, $categoryIds);
        }
    }

    /**
     * Determine whether the active guard is the platform admin (global, unscoped).
     */
    protected function currentGuardIsAdmin(): bool
    {
        return Auth::getDefaultDriver() === 'admin-api' || Auth::guard('admin-api')->check();
    }

    /**
     * Resolve the tenant_id from the authenticated user on a scoped guard.
     */
    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }
}
