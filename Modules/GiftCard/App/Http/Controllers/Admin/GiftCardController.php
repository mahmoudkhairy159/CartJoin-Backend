<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\GiftCard\App\Contracts\GiftCardServiceInterface;

final class GiftCardController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private GiftCardServiceInterface $service) {}

    public function overview(): JsonResponse
    {
        return $this->successResponse($this->service->platformOverview());
    }

    public function reconciliation(): JsonResponse
    {
        return $this->successResponse($this->service->platformReconciliation());
    }

    public function securityAlerts(): JsonResponse
    {
        return $this->successResponse($this->service->securityAlerts());
    }
}
