<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\FlashSale\App\Enums\FlashSaleStatus;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\resources\User\FlashSale\FlashSaleCollection;

class FlashSaleController extends Controller
{
    use ApiResponseTrait;

    public function active(Request $request): JsonResponse
    {
        try {
            $tenantId = $this->resolvedTenantId();

            if ($tenantId === null) {
                return $this->errorResponse(
                    [],
                    __('flashsale::app.flash-sales.not-found'),
                    404,
                );
            }

            $query = FlashSale::with(['products' => fn ($q) => $q->where('is_active', true)])
                ->where('tenant_id', $tenantId)
                ->where('status', FlashSaleStatus::ACTIVE)
                ->whereNotNull('starts_at')
                ->whereNotNull('ends_at')
                ->where('starts_at', '<=', now())
                ->where('ends_at', '>=', now());

            $flashSales = $query->paginate((int) $request->get('per_page', 10));

            return $this->successResponse(new FlashSaleCollection($flashSales));
        } catch (\Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    /**
     * Resolve the tenant id for storefront scoping.
     *
     * 1. If any scoped guard is authenticated, prefer that user's tenant_id.
     * 2. Otherwise read X-Tenant-ID from the request header, validate it
     *    is a positive integer, and confirm the tenant exists and is active.
     * 3. Unresolvable tenant → null (caller returns 404).
     *
     * tenant_id never comes from the request body or query parameters
     * (Constitution Principle I).
     */
    protected function resolvedTenantId(): ?int
    {
        // Prefer authenticated user's tenant_id when a scoped guard is active.
        foreach (['user-api', 'tenant-api', 'vendor-api'] as $guard) {
            if (Auth::guard($guard)->check()) {
                $tenantId = Auth::guard($guard)->user()->tenant_id;
                if ($tenantId !== null) {
                    return (int) $tenantId;
                }
            }
        }

        // Fallback: validated public X-Tenant-ID header.
        $raw = request()->header('X-Tenant-ID');

        if ($raw === null || $raw === '') {
            return null;
        }

        if (! ctype_digit($raw)) {
            return null;
        }

        $tenantId = (int) $raw;

        if ($tenantId <= 0) {
            return null;
        }

        // Confirm the tenant exists and is active.
        $tenant = DB::table('tenants')->where('id', $tenantId)->where('is_active', 1)->first();

        return $tenant ? $tenantId : null;
    }
}
