<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ApiPagination;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\GiftCard\App\Contracts\GiftCardOperationsInterface;
use Modules\GiftCard\App\Contracts\GiftCardServiceInterface;
use Modules\GiftCard\App\Http\Requests\Admin\GiftCard\PlatformOverviewRequest;
use Modules\GiftCard\App\Http\Requests\Admin\GiftCard\PlatformReportRequest;

final class GiftCardController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private GiftCardServiceInterface $service, private GiftCardOperationsInterface $operations) {}

    public function overview(PlatformOverviewRequest $request): JsonResponse
    {
        return $this->successResponse($this->service->platformOverview(
            $request->tenantFilter(),
            ApiPagination::limit($request->validated('per_page')),
        ));
    }

    public function reconciliation(PlatformReportRequest $request): JsonResponse
    {
        return $this->successResponse($this->operations->legacyReconciliation($request->tenantFilter()));
    }

    public function securityAlerts(PlatformReportRequest $request): JsonResponse
    {
        return $this->successResponse($this->operations->securityStatus($request->tenantFilter()));
    }
}
