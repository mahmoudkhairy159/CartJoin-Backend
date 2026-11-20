<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Coupon\App\Contracts\CouponServiceInterface;
use Modules\Coupon\App\Http\Requests\Admin\Coupon\StoreCouponRequest;
use Modules\Coupon\App\Http\Requests\Admin\Coupon\UpdateCouponRequest;
use Modules\Coupon\App\resources\Admin\Coupon\CouponCollection;
use Modules\Coupon\App\resources\Admin\Coupon\CouponResource;
use Modules\Coupon\App\resources\Admin\CouponRedemption\CouponRedemptionCollection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Platform Admin surface — cross-tenant coupon management (REQ-042-001).
 * The admin guard is unscoped by design, so tenant_id IS body-sourced here.
 */
class CouponController extends BaseController
{
    public function __construct(
        protected CouponServiceInterface $couponService
    ) {
        Auth::setDefaultDriver('admin-api');

        $this->middleware('auth:admin-api');
        $this->middleware('permission:coupons.show')->only(['index', 'show']);
        $this->middleware('permission:coupons.create')->only(['store']);
        $this->middleware('permission:coupons.update')->only(['update']);
        $this->middleware('permission:coupons.destroy')->only(['destroy']);
        $this->middleware('permission:coupons.redemptions.show')->only(['redemptions']);
        $this->middleware('permission:coupons.export')->only(['export']);
    }

    /**
     * Whitelist the filters an export may use rather than forwarding the
     * whole request, so an unexpected key cannot reach the filter chain.
     */
    protected function exportFilters(Request $request): array
    {
        return $request->only([
            'search', 'tenantId', 'type', 'isActive', 'active',
            'expired', 'firstOrderOnly', 'valueRange', 'dateRange',
        ]);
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

    protected function indexFilters(Request $request): array
    {
        return $request->only([
            'search', 'tenantId', 'type', 'isActive', 'active', 'expired',
            'firstOrderOnly', 'valueRange', 'dateRange',
        ]);
    }

    protected function indexWith(): array
    {
        return ['tenant:id,code', 'tenant.translations', 'translations'];
    }

    protected function indexWithCount(): array
    {
        return ['redemptions'];
    }

    protected function showWith(): array
    {
        // Product/category names are Astrotomic-translatable — the resource's
        // restricted_* name lists need the translations loaded with the
        // relations, never a column projection.
        return ['tenant:id,code', 'tenant.translations', 'currency', 'translations', 'products.translations', 'categories.translations'];
    }

    protected function showWithCount(): array
    {
        return ['redemptions', 'products', 'categories'];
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

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function store(StoreCouponRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function update(UpdateCouponRequest $request, int $id): JsonResponse
    {
        return $this->handleUpdate($request, $id);
    }

    /**
     * Deleting a coupon that has been redeemed would orphan financial
     * history, so that is a 422 business-rule refusal rather than the
     * BaseController's generic 500.
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $coupon = $this->couponService->findOneById($id);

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

    /**
     * Redemption history for one coupon.
     */
    public function redemptions(Request $request, int $id): JsonResponse
    {
        try {
            $this->couponService->findOneById($id);

            $redemptions = $this->couponService->getRedemptions(
                $id,
                $request->only(['search', 'userId', 'orderId', 'invoiceId', 'status', 'amountRange', 'dateRange']),
                (int) $request->get('per_page', 10),
            );

            return $this->successResponse(new CouponRedemptionCollection($redemptions));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
