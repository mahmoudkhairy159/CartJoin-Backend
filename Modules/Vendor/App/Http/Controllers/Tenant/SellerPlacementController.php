<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Vendor\App\Services\SellerPlacements;

final class SellerPlacementController
{
    use ApiResponseTrait;

    public function __construct(private readonly TenantContextInterface $context, private readonly SellerPlacements $placements) {}

    public function index(int $link): JsonResponse
    {
        return $this->successResponse($this->placements->list((int) $this->context->id(), $link));
    }

    public function store(Request $request, int $link): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'min:1'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i:sP', 'after:now'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i:sP', 'after:starts_at'],
        ]);

        return $this->successResponse(['id' => $this->placements->create((int) $this->context->id(), $link, (int) auth('tenant-api')->id(), $data)], '', 201);
    }

    public function verify(Request $request, int $link, int $placement): JsonResponse
    {
        $data = $request->validate(['payment_reference' => ['required', 'regex:/^[A-Za-z0-9][A-Za-z0-9._:\/-]{0,127}$/']]);
        $this->placements->verify((int) $this->context->id(), $link, $placement, (int) auth('tenant-api')->id(), $data['payment_reference']);

        return $this->successResponse(null);
    }

    public function destroy(int $link, int $placement): JsonResponse
    {
        $this->placements->cancel((int) $this->context->id(), $link, $placement);

        return $this->successResponse(null);
    }
}
