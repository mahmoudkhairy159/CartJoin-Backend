<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FlashSale\App\Enums\FlashSaleStatus;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\resources\User\FlashSale\FlashSaleCollection;

class FlashSaleController extends Controller
{
    use ApiResponseTrait;

    public function active(Request $request): JsonResponse
    {
        try {
            $tenantId = $request->header('X-Tenant-Id') ?? $request->get('tenant_id');

            $query = FlashSale::with(['products' => fn ($q) => $q->where('is_active', true)])
                ->where('status', FlashSaleStatus::ACTIVE)
                ->whereNotNull('starts_at')
                ->whereNotNull('ends_at')
                ->where('starts_at', '<=', now())
                ->where('ends_at', '>=', now());

            if ($tenantId) {
                $query->where('tenant_id', (int) $tenantId);
            }

            $flashSales = $query->paginate((int) $request->get('per_page', 10));

            return $this->successResponse(new FlashSaleCollection($flashSales));
        } catch (\Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
