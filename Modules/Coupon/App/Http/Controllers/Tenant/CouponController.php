<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Coupon\App\Contracts\CouponServiceInterface;
use Modules\Coupon\App\Http\Requests\Tenant\Coupon\CreateCouponBatchRequest;
use Modules\Coupon\App\Http\Requests\Tenant\Coupon\StoreCouponRequest;
use Modules\Coupon\App\Http\Requests\Tenant\Coupon\UpdateCouponRequest;
use Modules\Coupon\App\Models\Coupon;
use Modules\Coupon\App\resources\Tenant\Coupon\CouponBatchCollection;
use Modules\Coupon\App\resources\Tenant\Coupon\CouponBatchResource;
use Modules\Coupon\App\resources\Tenant\Coupon\CouponCollection;
use Modules\Coupon\App\resources\Tenant\Coupon\CouponResource;
use Modules\Coupon\App\resources\Tenant\CouponRedemption\CouponRedemptionCollection;
use Modules\Settings\App\Exceptions\FeatureUnavailableException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tenant Admin surface — own-tenant coupon CRUD (REQ-042-001).
 *
 * Every read/write is checked against the authenticated tenant and a
 * cross-tenant id returns 404, never 403, so a tenant cannot probe whether a
 * coupon id exists elsewhere (constitution Principle I).
 */
class CouponController extends BaseController
{
    public function __construct(
        protected CouponServiceInterface $couponService
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:coupons.show')->only(['index', 'show', 'batches']);
        $this->middleware('tenantPermission:coupons.create')->only(['store', 'storeBatch']);
        $this->middleware('tenantPermission:coupons.update')->only(['update']);
        $this->middleware('tenantPermission:coupons.destroy')->only(['destroy']);
        $this->middleware('tenantPermission:coupons.redemptions.show')->only(['redemptions']);
        $this->middleware('tenantPermission:coupons.export')->only(['export', 'exportBatch']);
    }

    /**
     * Force the tenant scope onto every export, so a crafted `tenantId`
     * query parameter cannot widen it to another tenant's coupons.
     */
    protected function exportFilters(Request $request): array
    {
        return array_merge(
            $request->only(['search', 'type', 'isActive', 'active', 'expired', 'firstOrderOnly', 'valueRange', 'dateRange']),
            ['tenantId' => $this->resolvedTenantId()],
        );
    }

    protected function getService(): CouponServiceInterface
    {
        return $this->couponService;
    }

    protected function resourceClass(): string
    {
        return CouponResource::class;
    }

    protected function collectionClass(): string
    {
        return CouponCollection::class;
    }

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'code',
            'type',
            'value',
            'is_active',
            'starts_at',
            'ends_at',
        ];
    }

    protected function indexFilters(Request $request): array
    {
        return array_merge(
            $request->only(['search', 'type', 'isActive', 'active', 'firstOrderOnly', 'valueRange', 'dateRange']),
            ['tenantId' => $this->resolvedTenantId()],
        );
    }

    protected function indexWith(): array
    {
        return ['translations'];
    }

    protected function indexWithCount(): array
    {
        return ['redemptions'];
    }

    protected function showWith(): array
    {
        // Translations ride along: BaseCouponResource's display-only
        // restricted_* name lists read the translatable product/category
        // names, and without the translations eager load those accessors
        // would lazy-query per product.
        return ['translations', 'products.translations', 'categories.translations'];
    }

    protected function createdMessage(): string
    {
        return __('coupon::app.coupons.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('coupon::app.coupons.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('coupon::app.coupons.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('coupon::app.coupons.not-found');
    }

    /**
     * Resolve the tenant id lazily inside action methods: Laravel builds the
     * controller before the middleware pipeline runs, so the JWT guard may
     * not be resolved during __construct.
     */
    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }

    /**
     * A coupon owned by another tenant is reported as missing, not forbidden.
     *
     * @throws \Exception
     */
    protected function requireTenantOwnership(int $id): Coupon
    {
        $coupon = $this->couponService->findOneById($id);

        if ((int) $coupon->tenant_id !== (int) $this->resolvedTenantId()) {
            throw new \Exception(__('coupon::app.coupons.not-found'));
        }

        return $coupon;
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function store(StoreCouponRequest $request): JsonResponse
    {
        try {
            $this->couponService->createOne($request->validated());

            return $this->messageResponse($this->createdMessage(), true, 201);
        } catch (FeatureUnavailableException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function batches(Request $request): JsonResponse
    {
        $batches = $this->couponService->listBatches(max(1, min(100, $request->integer('per_page', 15))));

        return $this->successResponse(new CouponBatchCollection($batches));
    }

    public function storeBatch(CreateCouponBatchRequest $request): JsonResponse
    {
        $batch = $this->couponService->createBatch($request->validated());

        return $this->successResponse(new CouponBatchResource($batch), '', $batch->wasRecentlyCreated ? 201 : 200);
    }

    public function exportBatch(int $id): StreamedResponse
    {
        $codes = $this->couponService->batchCodes($id);

        // Generation restricts codes to CSV-safe ASCII. A batch has at most
        // 100 entries, so downloading it only reads and streams a small file.
        return response()->streamDownload(
            static function () use ($codes): void {
                echo implode("\r\n", ['code', ...$codes])."\r\n";
            },
            "coupon-batch-{$id}.csv",
            ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store'],
        );
    }

    public function show(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleShow($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function update(UpdateCouponRequest $request, int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleUpdate($request, $id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Deleting a coupon that has been redeemed would orphan financial
     * history, so that is a 422 business-rule refusal rather than the
     * BaseController's generic 500.
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $coupon = $this->requireTenantOwnership($id);

            if ($coupon->redemptions()->exists()) {
                return $this->errorResponse([], __('coupon::app.coupons.has-redemptions'), 422);
            }

            return $this->handleDestroy($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function export(): JsonResponse|BinaryFileResponse
    {
        return $this->handleExport(1000);
    }

    public function redemptions(Request $request, int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            $redemptions = $this->couponService->getRedemptions(
                $id,
                $request->only(['search', 'userId', 'orderId', 'invoiceId', 'status', 'amountRange', 'dateRange']),
                (int) $request->get('per_page', 10),
            );

            $redemptions->getCollection()->load(['order:id,order_number', 'user:id,name']);

            return $this->successResponse(new CouponRedemptionCollection($redemptions));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
