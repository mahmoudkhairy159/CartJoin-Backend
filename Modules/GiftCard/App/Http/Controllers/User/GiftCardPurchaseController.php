<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Support\ApiPagination;
use App\Traits\ApiResponseTrait;
use App\Traits\ResolvesTenantContext;
use Illuminate\Http\JsonResponse;
use Modules\GiftCard\App\Contracts\GiftCardPurchaseInterface;
use Modules\GiftCard\App\Http\Requests\User\GiftCardPageRequest;
use Modules\GiftCard\App\Http\Requests\User\PurchaseGiftCardRequest;

final class GiftCardPurchaseController extends Controller
{
    use ApiResponseTrait, ResolvesTenantContext;

    public function __construct(private readonly GiftCardPurchaseInterface $purchases) {}

    public function offers(GiftCardPageRequest $request): JsonResponse
    {
        return $this->successResponse($this->purchases->offerPage(
            $this->resolvedTenantId() ?? abort(404),
            ApiPagination::limit($request->validated('per_page')),
        ));
    }

    public function index(GiftCardPageRequest $request): JsonResponse
    {
        return $this->successResponse($this->purchases->orders(
            $this->resolvedTenantId() ?? abort(404), (int) auth('user-api')->id(), (int) $request->validated('per_page', 20),
        ));
    }

    public function show(string $publicId): JsonResponse
    {
        return $this->successResponse($this->purchases->show($this->resolvedTenantId() ?? abort(404), (int) auth('user-api')->id(), $publicId));
    }

    public function store(PurchaseGiftCardRequest $request): JsonResponse
    {
        return $this->successResponse($this->purchases->purchase(
            $this->resolvedTenantId() ?? abort(404), (int) auth('user-api')->id(), $request->validated(),
        ), '', 201);
    }
}
