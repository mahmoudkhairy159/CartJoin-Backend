<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use App\Traits\ResolvesTenantContext;
use Illuminate\Http\JsonResponse;
use Modules\GiftCard\App\Contracts\GiftCardPurchaseInterface;
use Modules\GiftCard\App\Http\Requests\Tenant\GiftCardPageRequest;
use Modules\GiftCard\App\Http\Requests\Tenant\DecideGiftCardChargebackRequest;
use Modules\GiftCard\App\Http\Requests\Tenant\ReportGiftCardChargebackRequest;
use Modules\GiftCard\App\Http\Requests\Tenant\SaveGiftCardOfferRequest;

final class GiftCardPurchaseController extends Controller
{
    use ApiResponseTrait, ResolvesTenantContext;

    public function __construct(private readonly GiftCardPurchaseInterface $purchases) {}

    public function offers(): JsonResponse
    {
        return $this->successResponse($this->purchases->offers($this->resolvedTenantId() ?? abort(404), true));
    }

    public function storeOffer(SaveGiftCardOfferRequest $request): JsonResponse
    {
        return $this->successResponse($this->purchases->saveOffer(
            $this->resolvedTenantId() ?? abort(404), $request->validated(), null, (int) auth('tenant-api')->id(),
        ), '', 201);
    }

    public function updateOffer(SaveGiftCardOfferRequest $request, string $publicId): JsonResponse
    {
        return $this->successResponse($this->purchases->saveOffer(
            $this->resolvedTenantId() ?? abort(404), $request->validated(), $publicId, (int) auth('tenant-api')->id(),
        ));
    }

    public function index(GiftCardPageRequest $request): JsonResponse
    {
        return $this->successResponse($this->purchases->orders(
            $this->resolvedTenantId() ?? abort(404), null, (int) $request->validated('per_page', 20),
        ));
    }

    public function show(string $publicId): JsonResponse
    {
        return $this->successResponse($this->purchases->show($this->resolvedTenantId() ?? abort(404), null, $publicId));
    }

    public function decideChargeback(DecideGiftCardChargebackRequest $request, string $publicId): JsonResponse
    {
        return $this->successResponse($this->purchases->decideChargeback(
            $this->resolvedTenantId() ?? abort(404), $publicId, (int) auth('tenant-api')->id(),
            $request->validated('decision'), $request->validated('reason'),
        ));
    }

    public function chargeback(ReportGiftCardChargebackRequest $request, string $publicId): JsonResponse
    {
        return $this->successResponse($this->purchases->reportChargeback(
            $this->resolvedTenantId() ?? abort(404), $publicId, (int) auth('tenant-api')->id(),
            $request->validated('evidence_reference'), $request->validated('reason'),
        ), '', 202);
    }
}
