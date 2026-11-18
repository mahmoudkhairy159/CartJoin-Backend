<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Controllers\Tenant;

use Illuminate\Http\JsonResponse;
use Modules\Product\App\Http\Requests\Tenant\Product\ProductReviewRequest;

final class ProductReviewController extends \Modules\Product\App\Http\Controllers\Shared\ProductReviewController
{
    protected string $guard = 'tenant-api';

    public function state(ProductReviewRequest $request, int $id): JsonResponse
    {
        return $this->respond(fn () => $this->reviews->state($id));
    }

    public function events(ProductReviewRequest $request, int $id): JsonResponse
    {
        return $this->respond(fn () => $this->reviews->events($id, (int) ($request->validated()['before_id'] ?? 0) ?: null));
    }

    public function approve(ProductReviewRequest $request, int $id): JsonResponse
    {
        return $this->respond(fn () => $this->reviews->approve($id, $request->validated()));
    }

    public function reject(ProductReviewRequest $request, int $id): JsonResponse
    {
        return $this->respond(fn () => $this->reviews->reject($id, $request->validated()));
    }

    public function unpublish(ProductReviewRequest $request, int $id): JsonResponse
    {
        return $this->respond(fn () => $this->reviews->unpublish($id));
    }
}
