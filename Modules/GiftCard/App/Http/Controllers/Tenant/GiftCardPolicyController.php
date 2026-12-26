<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use App\Traits\ResolvesTenantContext;
use Illuminate\Http\JsonResponse;
use Modules\GiftCard\App\Contracts\GiftCardPolicyServiceInterface;
use Modules\GiftCard\App\Enums\GiftCardType;
use Modules\GiftCard\App\Http\Requests\Tenant\UpdateGiftCardPolicyRequest;
use Modules\GiftCard\App\Http\Resources\Tenant\GiftCardPolicyResource;

final class GiftCardPolicyController extends Controller
{
    use ApiResponseTrait,ResolvesTenantContext;

    public function __construct(private GiftCardPolicyServiceInterface $service) {}

    private function tenantId(): int
    {
        return $this->resolvedTenantId() ?? abort(404);
    }

    public function show(string $type): JsonResponse
    {
        $policy = $this->service->get($this->tenantId(), GiftCardType::fromKey($type)) ?? abort(404);

        return $this->successResponse(new GiftCardPolicyResource($policy));
    }

    public function update(UpdateGiftCardPolicyRequest $r, string $type): JsonResponse
    {
        return $this->successResponse(new GiftCardPolicyResource($this->service->upsert($this->tenantId(), GiftCardType::fromKey($type), $r->validated(), auth('tenant-api')->user())));
    }
}
