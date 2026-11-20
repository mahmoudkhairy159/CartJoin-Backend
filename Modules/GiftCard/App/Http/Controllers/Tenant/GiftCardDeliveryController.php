<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use App\Traits\ResolvesTenantContext;
use Illuminate\Http\JsonResponse;
use Modules\GiftCard\App\Contracts\GiftCardDeliveryInterface;
use Modules\GiftCard\App\Http\Requests\Tenant\ReissueGiftCardRequest;

final class GiftCardDeliveryController extends Controller
{
    use ApiResponseTrait, ResolvesTenantContext;

    public function __construct(private readonly GiftCardDeliveryInterface $delivery) {}

    public function index(string $publicId): JsonResponse
    {
        return $this->successResponse($this->delivery->history($this->resolvedTenantId() ?? abort(404), $publicId));
    }

    public function reissue(ReissueGiftCardRequest $request, string $publicId): JsonResponse
    {
        return $this->successResponse($this->delivery->reissue(
            $this->resolvedTenantId() ?? abort(404), $publicId, (int) auth('tenant-api')->id(),
            $request->validated('reason'),
        ), '', 202);
    }
}
