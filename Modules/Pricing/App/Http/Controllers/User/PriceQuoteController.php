<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Pricing\App\Contracts\BuyerPriceQuoteServiceInterface;
use Modules\Pricing\App\Http\Requests\User\PriceQuote\BuyerPriceQuoteRequest;
use Modules\Pricing\App\resources\User\PriceQuote\BuyerDisplayQuoteResource;
use Modules\Pricing\App\resources\User\PriceQuote\PriceQuoteResource;

class PriceQuoteController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly BuyerPriceQuoteServiceInterface $quotes,
        private readonly TenantContextInterface $tenantContext,
    ) {}

    public function show(BuyerPriceQuoteRequest $request, int $variant): JsonResponse
    {
        $tenantId = $this->tenantId();
        $buyerId = $this->buyerId();
        $quantity = max(1, $request->integer('quantity', 1));

        if ($request->validated('mode') === 'display') {
            $quote = $this->quotes->display($tenantId, $buyerId, [$variant], $quantity, $request->displayCurrencyId(), includeBreaks: true)[0] ?? null;

            return $quote === null ? $this->notFound() : $this->noStore($this->successResponse(new BuyerDisplayQuoteResource($quote)));
        }

        $quote = $this->quotes->preview(
            $tenantId,
            $buyerId,
            $variant,
            $quantity,
            $request->string('coupon_code')->toString() ?: null,
            $request->string('channel', 'web')->toString(),
        );

        return $quote === null ? $this->notFound() : $this->noStore($this->successResponse(new PriceQuoteResource($quote)));
    }

    public function display(BuyerPriceQuoteRequest $request): JsonResponse
    {
        $quotes = $this->quotes->display(
            $this->tenantId(),
            $this->buyerId(),
            array_map('intval', $request->validated('variant_ids')),
            $request->integer('quantity', 1),
            $request->displayCurrencyId(),
        );

        return $this->noStore($this->successResponse(['quotes' => BuyerDisplayQuoteResource::collection($quotes)]));
    }

    private function buyerId(): ?int
    {
        $buyer = Auth::guard('user-api')->user();

        return $buyer !== null && ! $buyer->is_guest ? (int) $buyer->getAuthIdentifier() : null;
    }

    private function tenantId(): int
    {
        return $this->tenantContext->id() ?? throw new TenantContextMissing(static::class);
    }

    private function notFound(): JsonResponse
    {
        return $this->noStore($this->errorResponse([], __('pricing::app.product-price.not-found'), 404));
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        return $response->header('Cache-Control', 'private, no-store');
    }
}
