<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use App\Traits\ResolvesTenantContext;
use Illuminate\Http\JsonResponse;
use Modules\GiftCard\App\Contracts\GiftCardServiceInterface;
use Modules\GiftCard\App\Http\Requests\User\ClaimGiftCardRequest;
use Modules\GiftCard\App\Http\Requests\User\GiftCardPageRequest;
use Modules\GiftCard\App\Http\Requests\User\ValidateGiftCardRequest;
use Modules\GiftCard\App\Http\Resources\User\GiftCardResource;

final class GiftCardController extends Controller
{
    use ApiResponseTrait,ResolvesTenantContext;

    public function __construct(private GiftCardServiceInterface $giftCards) {}

    public function index(GiftCardPageRequest $request): JsonResponse
    {
        $cards = $this->giftCards->listOwned($this->tenantId(), (int) auth('user-api')->id(), max(1, min(100, (int) $request->validated('per_page', 15))));

        return $this->successResponse(['items' => GiftCardResource::collection($cards->items()), 'pagination' => ['current_page' => $cards->currentPage(), 'last_page' => $cards->lastPage(), 'per_page' => $cards->perPage(), 'total' => $cards->total()]]);
    }

    public function show(string $publicId): JsonResponse
    {
        return $this->successResponse(new GiftCardResource($this->giftCards->showOwned($this->tenantId(), (int) auth('user-api')->id(), $publicId)));
    }

    public function validateCard(ValidateGiftCardRequest $request): JsonResponse
    {
        $result = $this->giftCards->validate($this->tenantId(), strtoupper($request->string('currency_code')->toString()), $request->string('code')->toString());

        return $this->successResponse($result->toArray());
    }

    public function claim(ClaimGiftCardRequest $request): JsonResponse
    {
        $card = $this->giftCards->claim($this->tenantId(), (int) auth('user-api')->id(), $request->string('code')->toString());

        return $this->successResponse(new GiftCardResource($card));
    }

    private function tenantId(): int
    {
        return $this->resolvedTenantId() ?? abort(404);
    }
}
