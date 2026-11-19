<?php

declare(strict_types=1);

namespace Modules\Banner\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Banner\App\Contracts\BannerDestinationServiceInterface;
use Modules\Banner\App\Enums\BannerDestinationType;
use Modules\Banner\App\Http\Requests\Tenant\Banner\BannerDestinationOptionsRequest;

class BannerDestinationController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly BannerDestinationServiceInterface $destinations,
        private readonly TenantContextInterface $tenantContext,
    ) {}

    public function index(BannerDestinationOptionsRequest $request): JsonResponse
    {
        $tenantId = $this->tenantContext->id() ?? throw new TenantContextMissing(static::class);
        $data = $request->validated();
        $type = BannerDestinationType::fromKey($data['type']);
        $id = isset($data['id']) ? (int) $data['id'] : null;
        $options = $this->destinations->options(
            $tenantId,
            $type,
            $data['search'] ?? null,
            $id,
        );

        if ($id !== null && $options === []) {
            return $this->errorResponse([], __('banner::app.banners.unavailable-destination'), 404);
        }

        return $this->successResponse($options);
    }
}
