<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\ApiPagination;
use Carbon\CarbonImmutable;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Coupon\App\Contracts\CouponRedemptionHistoryRepositoryInterface;
use Modules\Coupon\App\Contracts\CouponServiceInterface;
use Modules\Coupon\App\Enums\CouponType;
use Modules\Coupon\App\Exports\CouponsExport;
use Modules\Coupon\App\Models\Coupon;
use Modules\Coupon\App\Models\CouponBatch;
use Modules\Coupon\App\Repositories\CouponBatchRepository;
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
        private readonly CouponRedemptionHistoryRepositoryInterface $redemptionRepository,
        private readonly CouponBatchRepository $batchRepository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->couponRepository;
    }

    public function createOne(array $data): Model
    {
        unset($data['coupon_batch_id']);
        $data = $this->normalizeCode($data);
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

        $tenantId = (int) $data['tenant_id'];
        [$data, $productIds, $categoryIds] = $this->extractRestrictions($data);

        return DB::transaction(function () use ($data, $productIds, $categoryIds, $tenantId) {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
            $this->assertCodeIsAvailable($tenantId, (string) $data['code']);
            $this->validateTerms($data);
            app(FeaturePolicyServiceInterface::class)->assertAvailable($tenantId, 'tenant.coupons.create');

            return $this->createWithRestrictions($data, $productIds, $categoryIds);
        });
    }

    public function createBatch(array $data): CouponBatch
    {
        $tenantId = $this->requireBatchTenant();
        $quantity = (int) $data['quantity'];
        if ($quantity < 1 || $quantity > CouponBatch::MAX_QUANTITY) {
            $this->invalid(['quantity' => __('coupon::app.coupons.batch-count-invalid')]);
        }
        $requestId = strtolower($data['request_id']);
        $requestHash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        $prefix = strtoupper($data['prefix'] ?? 'CJ');
        $terms = Arr::except($data, ['batch_name', 'quantity', 'request_id', 'prefix']);
        [$terms, $productIds, $categoryIds] = $this->extractRestrictions($terms);
        $terms['tenant_id'] = $tenantId;
        $terms['usage_limit_global'] = 1;
        $terms['usage_limit_per_user'] = 1;

        return DB::transaction(function () use ($tenantId, $requestId, $requestHash, $data, $quantity, $terms, $prefix, $productIds, $categoryIds): CouponBatch {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();

            $batch = $this->batchRepository->tenantQuery($tenantId)->where('request_id', $requestId)->first();
            if ($batch !== null) {
                if ($batch->request_hash !== $requestHash) {
                    throw new HttpResponseException(response()->json([
                        'success' => false,
                        'statusCode' => 409,
                        'message' => __('coupon::app.coupons.batch-request-conflict'),
                    ], 409));
                }

                return $batch;
            }

            $this->validateTerms($terms);
            app(FeaturePolicyServiceInterface::class)->assertAvailable($tenantId, 'tenant.coupons.create');

            $batch = $this->batchRepository->createOne([
                'tenant_id' => $tenantId,
                'name' => $data['batch_name'],
                'quantity' => $quantity,
                'request_id' => $requestId,
                'request_hash' => $requestHash,
            ]);
            if (! $batch instanceof CouponBatch) {
                throw new Exception(__('basemodule::app.create-failed'));
            }

            $terms['coupon_batch_id'] = $batch->id;
            for ($index = 0; $index < $quantity; $index++) {
                do {
                    $suffix = strtoupper(bin2hex(random_bytes(10)));
                    $code = $prefix.'-'.$suffix;
                } while ($this->couponRepository->codeExistsForTenant($tenantId, $code));

                $this->createWithRestrictions([...$terms, 'code' => $code], $productIds, $categoryIds);
            }

            return $batch;
        });
    }

    public function listBatches(int $perPage): LengthAwarePaginator
    {
        return $this->batchRepository->tenantQuery($this->requireBatchTenant())
            ->orderByDesc('id')->paginate(ApiPagination::limit($perPage));
    }

    public function batchCodes(int $batchId): array
    {
        $tenantId = $this->requireBatchTenant();
        $this->batchRepository->tenantQuery($tenantId)->whereKey($batchId)->firstOrFail();

        return $this->couponRepository->codesForBatch($tenantId, $batchId);
    }

    private function requireBatchTenant(): int
    {
        $tenantId = $this->resolvedTenantId();
        abort_if($tenantId === null, 404);

        return $tenantId;
    }

    private function createWithRestrictions(array $data, ?array $productIds, ?array $categoryIds): Coupon
    {
        $coupon = parent::createOne($data);
        $this->syncRestrictions((int) $coupon->tenant_id, (int) $coupon->id, $productIds, $categoryIds);

        return $coupon;
    }

    public function updateOne(array $data, int $id): bool
    {
        $data = $this->normalizeCode($data);

        $coupon = $this->findOneById($id);
        $tenantId = (int) $coupon->tenant_id;
        if ($this->currentGuardIsAdmin() && isset($data['tenant_id'])) {
            $this->invalid(['tenant_id' => __('coupon::app.coupons.immutable-tenant')]);
        }
        unset($data['tenant_id']);

        [$data, $productIds, $categoryIds] = $this->extractRestrictions($data);

        return DB::transaction(function () use ($data, $id, $productIds, $categoryIds, $tenantId) {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
            $locked = $this->couponRepository->tenantQuery($tenantId)->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($locked->coupon_batch_id !== null
                && (array_diff_key($data, ['is_active' => true]) !== [] || $productIds !== null || $categoryIds !== null)) {
                $this->invalid(['coupon' => __('coupon::app.coupons.batch-terms-immutable')]);
            }
            if (isset($data['code'])) {
                $this->assertCodeIsAvailable($tenantId, (string) $data['code'], $id);
            }
            $this->validateTerms($data, $locked);
            if ($this->expandsActiveTerms($locked, $data, $productIds, $categoryIds)) {
                app(FeaturePolicyServiceInterface::class)->assertAvailable($tenantId, 'tenant.coupons.create');
            }

            $updated = parent::updateOne($data, $id);

            // Only touch the pivots when the caller actually sent them —
            // omitting the key leaves the existing restrictions alone.
            if ($productIds !== null || $categoryIds !== null) {
                $this->syncRestrictions($tenantId, $id, $productIds, $categoryIds);
            }

            return $updated;
        });
    }

    private function validateTerms(array $data, ?Coupon $current = null): void
    {
        $errors = [];
        $amountFields = ['value', 'min_order_amount', 'max_discount_amount'];
        foreach ($amountFields as $field) {
            if (isset($data[$field]) && preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', (string) $data[$field]) !== 1) {
                $errors[$field] = __('coupon::app.coupons.invalid-money');
            }
        }
        $type = $data['type'] ?? $current?->type;
        $value = (string) ($data['value'] ?? $current?->value ?? '0');
        if (! isset($errors['value']) && ($current === null || isset($data['value']) || isset($data['type']))) {
            if ($type === CouponType::PERCENTAGE->value && bccomp($value, '100.00', 2) > 0) {
                $errors['value'] = __('coupon::app.coupons.percentage-out-of-range');
            } elseif ($type !== CouponType::FREE_SHIPPING->value && bccomp($value, '0.00', 2) <= 0) {
                $errors['value'] = __('coupon::app.coupons.positive-value');
            }
        }
        if (array_key_exists('starts_at', $data) || array_key_exists('ends_at', $data)) {
            $start = array_key_exists('starts_at', $data) ? $data['starts_at'] : $current?->starts_at;
            $end = array_key_exists('ends_at', $data) ? $data['ends_at'] : $current?->ends_at;
            if ($start !== null && $end !== null && CarbonImmutable::parse($end)->lte(CarbonImmutable::parse($start))) {
                $errors['ends_at'] = __('validation.after', ['attribute' => 'ends_at', 'date' => 'starts_at']);
            }
        }

        if ($errors !== []) {
            $this->invalid($errors);
        }
    }

    /** @param array<string, string> $errors */
    private function invalid(array $errors): never
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'errors' => array_map(static fn (string $message): array => [$message], $errors),
            'message' => __('basemodule::app.validation-error-message'),
            'statusCode' => 422,
        ], 422));
    }

    private function expandsActiveTerms(Coupon $coupon, array $data, ?array $productIds, ?array $categoryIds): bool
    {
        if (! (bool) ($data['is_active'] ?? $coupon->is_active)) {
            return false;
        }
        if (! (bool) $coupon->is_active) {
            return true;
        }

        $terms = ['code', 'currency_id', 'type', 'value', 'min_order_amount',
            'max_discount_amount', 'usage_limit_global', 'usage_limit_per_user', 'is_stackable',
            'starts_at', 'ends_at', 'first_order_only'];
        $candidate = clone $coupon;
        $candidate->fill(array_intersect_key($data, array_flip($terms)));
        if ($candidate->isDirty(['code', 'currency_id', 'type'])
            || (! $coupon->is_stackable && $candidate->is_stackable)
            || ($coupon->first_order_only && ! $candidate->first_order_only)
            || ($coupon->starts_at !== null && ($candidate->starts_at === null || $candidate->starts_at->lt($coupon->starts_at)))
            || ($coupon->ends_at !== null && ($candidate->ends_at === null || $candidate->ends_at->gt($coupon->ends_at)))
            || bccomp((string) ($candidate->min_order_amount ?? '0'), (string) ($coupon->min_order_amount ?? '0'), 2) < 0
        ) {
            return true;
        }
        foreach (['value', 'max_discount_amount', 'usage_limit_global', 'usage_limit_per_user'] as $field) {
            $before = $coupon->getAttribute($field);
            $after = $candidate->getAttribute($field);
            if ($before !== null && ($after === null || bccomp((string) $after, (string) $before, 2) > 0)) {
                return true;
            }
        }

        return ($productIds !== null && $this->expandsEligibility($productIds, $coupon->products()->allRelatedIds()->all()))
            || ($categoryIds !== null && $this->expandsEligibility($categoryIds, $coupon->categories()->allRelatedIds()->all()));
    }

    private function expandsEligibility(array $selected, array $current): bool
    {
        return $current !== [] && ($selected === [] || array_diff($selected, $current) !== []);
    }

    /**
     * A coupon that has been redeemed is financial history — deleting it
     * would orphan the redemption records that Commission and Refund read.
     * documentation/modules/coupon.md: "not allowed if redemptions exist".
     */
    public function deleteOne(int $id): bool
    {
        $coupon = $this->findOneById($id);

        $tenantId = (int) $coupon->tenant_id;

        return DB::transaction(function () use ($id, $tenantId): bool {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
            $locked = $this->couponRepository->tenantQuery($tenantId)->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($locked->coupon_batch_id !== null) {
                $this->invalid(['coupon' => __('coupon::app.coupons.batch-code-retained')]);
            }
            if ($locked->redemptions()->exists()) {
                $this->invalid(['coupon' => __('coupon::app.coupons.has-redemptions')]);
            }

            return parent::deleteOne($id);
        });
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
        return $this->redemptionRepository->history($couponId, null, $filters, ApiPagination::limit($perPage));
    }

    public function getTenantRedemptions(int $tenantId, int $couponId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->redemptionRepository->history($couponId, $tenantId, $filters, ApiPagination::limit($perPage));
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
            $this->invalid(['code' => __('coupon::app.coupons.code-already-taken', ['code' => $code])]);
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
