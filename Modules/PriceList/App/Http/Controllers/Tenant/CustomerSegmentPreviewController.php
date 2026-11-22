<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\PriceList\App\Contracts\CustomerSegmentPreviewInterface;
use Modules\PriceList\App\Http\Requests\Tenant\UserGroup\PreviewCustomerSegmentRequest;

final class CustomerSegmentPreviewController
{
    use ApiResponseTrait;

    public function __construct(
        private readonly TenantContextInterface $tenant,
        private readonly CustomerSegmentPreviewInterface $segments,
    ) {}

    public function __invoke(PreviewCustomerSegmentRequest $request): JsonResponse
    {
        return $this->successResponse($this->segments->preview(
            $this->tenant->id() ?? abort(404),
            $request->integer('days'),
            $request->integer('minimum_orders'),
            $request->validated('minimum_net_spend'),
        ));
    }

    public function show(int $id): JsonResponse
    {
        return $this->successResponse($this->segments->current($this->tenant->id() ?? abort(404), $id));
    }

    public function publish(PreviewCustomerSegmentRequest $request, int $id): JsonResponse
    {
        return $this->successResponse($this->segments->publish(
            $this->tenant->id() ?? abort(404), $id, $request->validated(), $request->user('tenant-api'),
        ), statusCode: 201);
    }

    public function refresh(int $id): JsonResponse
    {
        $this->segments->refresh($this->tenant->id() ?? abort(404), $id);

        return $this->successResponse([], statusCode: 202);
    }
}
