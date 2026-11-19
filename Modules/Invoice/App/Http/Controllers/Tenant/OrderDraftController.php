<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Invoice\App\Contracts\OrderDraftServiceInterface;
use Modules\Invoice\App\Exceptions\CheckoutValidationException;
use Modules\Invoice\App\Http\Requests\Tenant\StoreOrderDraftRequest;

final class OrderDraftController
{
    use ApiResponseTrait;

    public function __construct(private readonly OrderDraftServiceInterface $drafts, private readonly TenantContextInterface $context) {}

    public function index(): JsonResponse
    {
        return $this->successResponse($this->drafts->list((int) $this->context->id()));
    }

    public function store(StoreOrderDraftRequest $request): JsonResponse
    {
        try {
            return $this->successResponse($this->drafts->create((int) $this->context->id(), (int) auth('tenant-api')->id(), $request->validated()), statusCode: 201);
        } catch (CheckoutValidationException $error) {
            return $this->errorResponse($error->errors, $error->getMessage(), $error->getCode());
        }
    }

    public function revoke(string $draft): JsonResponse
    {
        return $this->successResponse($this->drafts->revoke((int) $this->context->id(), $draft));
    }
}
