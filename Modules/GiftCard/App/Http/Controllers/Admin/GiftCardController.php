<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ApiPagination;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\GiftCard\App\Contracts\GiftCardOperationsInterface;
use Modules\GiftCard\App\Contracts\GiftCardServiceInterface;

final class GiftCardController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private GiftCardServiceInterface $service, private GiftCardOperationsInterface $operations) {}

    public function overview(Request $request): JsonResponse
    {
        $validated = $request->validate(['tenantId' => ['nullable', 'integer', 'exists:tenants,id']]);

        return $this->successResponse($this->service->platformOverview(
            isset($validated['tenantId']) ? (int) $validated['tenantId'] : null,
            ApiPagination::limit($request->query('per_page')),
        ));
    }

    public function reconciliation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            // The sanctioned admin query-param scope (see specs/080): without it
            // the reconciliation covers every tenant that owns a gift card.
            'tenantId' => ['nullable', 'integer', 'exists:tenants,id'],
        ]);

        return $this->successResponse($this->operations->legacyReconciliation(
            isset($validated['tenantId']) ? (int) $validated['tenantId'] : null,
        ));
    }

    public function securityAlerts(Request $request): JsonResponse
    {
        $tenant = $request->validate(['tenantId' => ['nullable', 'integer', 'exists:tenants,id']])['tenantId'] ?? null;

        return $this->successResponse($this->operations->securityStatus($tenant === null ? null : (int) $tenant));
    }
}
