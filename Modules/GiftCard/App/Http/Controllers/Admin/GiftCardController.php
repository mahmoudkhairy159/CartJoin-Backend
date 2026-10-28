<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\GiftCard\App\Contracts\GiftCardServiceInterface;

final class GiftCardController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private GiftCardServiceInterface $service) {}

    public function overview(): JsonResponse
    {
        return $this->successResponse($this->service->platformOverview());
    }

    public function reconciliation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            // The sanctioned admin query-param scope (see specs/080): without it
            // the reconciliation covers every tenant that owns a gift card.
            'tenantId' => ['nullable', 'integer', 'exists:tenants,id'],
        ]);

        return $this->successResponse($this->service->platformReconciliation(
            isset($validated['tenantId']) ? (int) $validated['tenantId'] : null,
        ));
    }

    public function securityAlerts(): JsonResponse
    {
        return $this->successResponse($this->service->securityAlerts());
    }
}
