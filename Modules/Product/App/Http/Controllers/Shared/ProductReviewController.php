<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Controllers\Shared;

use App\Traits\ApiResponseTrait;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Product\App\Contracts\ProductReviewServiceInterface;
use Modules\Product\App\Exceptions\ProductReviewConflict;
use Modules\Product\App\resources\Shared\ProductReviewStateResource;

abstract class ProductReviewController extends Controller
{
    use ApiResponseTrait;

    protected string $guard = 'tenant-api';

    public function __construct(protected ProductReviewServiceInterface $reviews)
    {
        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:'.$this->guard);
        $prefix = match ($this->guard) {
            'admin-api' => 'permission:', 'tenant-api' => 'tenantPermission:', default => 'vendorPermission:'
        };
        $this->middleware($prefix.($this->guard === 'vendor-api' ? 'vendor.products.show' : 'catalog.products.show'))->only(['state', 'events']);
        $this->middleware($prefix.'catalog.products.publish')->only(['approve', 'reject', 'unpublish']);
        $this->middleware('vendorPermission:vendor.products.submit')->only(['submit']);
    }

    protected function respond(Closure $action): JsonResponse
    {
        try {
            return $this->successResponse(new ProductReviewStateResource($action()), __('product::app.review.saved'));
        } catch (ProductReviewConflict $error) {
            return $this->errorResponse(['code' => ['product-review-conflict']], $error->getMessage(), 409);
        } catch (ModelNotFoundException) {
            return $this->errorResponse([], __('product::app.products.not-found'), 404);
        } catch (AuthorizationException) {
            return $this->errorResponse([], __('basemodule::app.unauthorized'), 403);
        }
    }
}
