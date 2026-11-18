<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Controllers\Vendor;

use Illuminate\Http\JsonResponse;
use Modules\Product\App\Http\Requests\Vendor\Product\ProductReviewRequest;

final class ProductReviewController extends \Modules\Product\App\Http\Controllers\Shared\ProductReviewController
{
    protected string $guard = 'vendor-api';

    public function state(ProductReviewRequest $request, int $id): JsonResponse
    {
        return $this->respond(fn () => $this->reviews->state($id));
    }

    public function events(ProductReviewRequest $request, int $id): JsonResponse
    {
        return $this->respond(fn () => $this->reviews->events($id, (int) ($request->validated()['before_id'] ?? 0) ?: null));
    }

    public function submit(ProductReviewRequest $request, int $id): JsonResponse
    {
        return $this->respond(fn () => $this->reviews->submit($id, $request->validated()));
    }
}
