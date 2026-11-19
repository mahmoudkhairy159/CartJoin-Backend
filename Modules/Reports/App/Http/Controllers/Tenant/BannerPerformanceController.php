<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Reports\App\Http\Requests\Tenant\BannerPerformanceRequest;
use Modules\Storefront\App\Contracts\BannerMeasurementInterface;

final class BannerPerformanceController extends Controller
{
    use ApiResponseTrait;

    public function __invoke(BannerPerformanceRequest $request, TenantContextInterface $tenant, BannerMeasurementInterface $measurement): JsonResponse
    {
        $tenantId = $tenant->id();
        abort_if($tenantId === null, 404);

        $today = CarbonImmutable::today('UTC');
        $from = CarbonImmutable::parse($request->validated('from', $today->subDays(29)->toDateString()), 'UTC');
        $to = CarbonImmutable::parse($request->validated('to', $today->toDateString()), 'UTC');
        $data = $measurement->report($tenantId, $from, $to, (int) $request->validated('page', 1));

        return $this->successResponse($data)->header('Cache-Control', 'private, no-store');
    }
}
