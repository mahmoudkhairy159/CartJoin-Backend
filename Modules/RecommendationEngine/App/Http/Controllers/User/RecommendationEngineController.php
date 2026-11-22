<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\RecommendationEngine\App\Contracts\RecommendationServiceInterface;
use Modules\RecommendationEngine\App\Enums\RecommendationPlacement;
use Modules\RecommendationEngine\App\Enums\RecommendationRail;
use Modules\RecommendationEngine\App\Http\Resources\User\Recommendation\RecommendationRailResource;

/**
 * Public + user recommendation endpoints.
 *
 * Browse rails (related/fbt/trending/recently-viewed/track) are public per
 * the doc's Actors table; `personalized` is auth-gated in the route file.
 * The tenant is resolved from request context (X-Tenant-ID header or domain)
 * via the platform's tenant-resolution middleware — never from the body.
 */
class RecommendationEngineController extends Controller
{
    use ApiResponseTrait;

    protected string $guard = 'user-api';

    public function __construct(
        protected RecommendationServiceInterface $recommendationService,
    ) {}

    /**
     * Resolve the tenant id from request context. The platform's tenant-
     * resolution middleware populates this; fall back to the authed user's
     * tenant when present.
     */
    protected function resolveTenantId(Request $request): ?int
    {
        return app(TenantContextInterface::class)->id();
    }

    protected function resolveUserId(): ?int
    {
        $user = Auth::guard($this->guard)->user();

        return $user?->id;
    }

    public function related(int $id, Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $limit = $this->requestedLimit($request);
        $placement = $request->filled('placement')
            ? RecommendationPlacement::tryFrom($request->integer('placement'))
            : null;

        $rail = $this->recommendationService->forProduct($id, (int) $tenantId, $placement, $limit);

        return $this->successResponse(
            (new RecommendationRailResource($rail, RecommendationRail::RELATED))->resolve($request),
            '',
            200,
        );
    }

    public function frequentlyBoughtTogether(int $id, Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $limit = $this->requestedLimit($request);

        $rail = $this->recommendationService->frequentlyBoughtTogether($id, (int) $tenantId, $limit);

        return $this->successResponse(
            (new RecommendationRailResource($rail, RecommendationRail::FREQUENTLY_BOUGHT))->resolve($request),
            '',
            200,
        );
    }

    public function trending(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $limit = $this->requestedLimit($request);

        $rail = $this->recommendationService->trending((int) $tenantId, $limit);

        return $this->successResponse(
            (new RecommendationRailResource($rail, RecommendationRail::TRENDING))->resolve($request),
            '',
            200,
        );
    }

    public function recentlyViewed(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $userId = $this->resolveUserId();
        $sessionId = $request->header('X-Session-Id');
        $limit = $this->requestedLimit($request);

        $rail = $this->recommendationService->recentlyViewed((int) $tenantId, $userId, $sessionId, $limit);

        return $this->successResponse(
            (new RecommendationRailResource($rail, RecommendationRail::RECENTLY_VIEWED))->resolve($request),
            '',
            200,
        )->header('Cache-Control', 'private, no-store');
    }

    public function personalized(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $userId = $this->resolveUserId();
        $limit = $this->requestedLimit($request);

        $rail = $this->recommendationService->personalized((int) $userId, (int) $tenantId, $limit);

        return $this->successResponse(
            (new RecommendationRailResource($rail, RecommendationRail::PERSONALIZED))->resolve($request),
            '',
            200,
        )->header('Cache-Control', 'private, no-store');
    }

    /**
     * Telemetry beacon — records a recently-viewed entry (queued Redis write).
     * Always 202 Accepted; never blocks on the serve path (REQ-070-010).
     */
    public function trackView(int $id, Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $userId = $this->resolveUserId();
        $sessionId = $request->header('X-Session-Id');

        $this->recommendationService->recordView($id, (int) $tenantId, $userId, $sessionId);

        return $this->messageResponse(__('recommendationengine::app.tracking.accepted'), true, 202);
    }

    /**
     * Telemetry beacon — impression/click (queued metrics write).
     */
    public function track(int $productId, Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $data = $request->validate(['event' => ['sometimes', 'string', 'in:impression,click'], 'rail' => ['sometimes', 'string', 'max:32']]);
        $event = $data['event'] ?? 'impression';
        $railInput = $data['rail'] ?? 'related';

        $rail = RecommendationRail::tryFrom((int) $railInput)
            ?? $this->railFromKey($railInput);

        $this->recommendationService->recordImpression($productId, (int) $tenantId, $rail, $event);

        return $this->messageResponse(__('recommendationengine::app.tracking.accepted'), true, 202);
    }

    private function requestedLimit(Request $request): ?int
    {
        return $request->filled('limit') ? min(48, max(1, $request->integer('limit'))) : null;
    }

    protected function railFromKey(string $key): RecommendationRail
    {
        return match ($key) {
            'frequently_bought', 'fbt' => RecommendationRail::FREQUENTLY_BOUGHT,
            'recently_viewed' => RecommendationRail::RECENTLY_VIEWED,
            'personalized' => RecommendationRail::PERSONALIZED,
            'trending' => RecommendationRail::TRENDING,
            'bestseller' => RecommendationRail::BESTSELLER,
            default => RecommendationRail::RELATED,
        };
    }
}
