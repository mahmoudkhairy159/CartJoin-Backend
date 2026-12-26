<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Http\Controllers\Controller;
use App\Support\ApiPagination;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\RecommendationEngine\App\Contracts\RecommendationServiceInterface;
use Modules\RecommendationEngine\App\Enums\RecommendationExclusionScope;
use Modules\RecommendationEngine\App\Enums\RecommendationPlacement;
use Modules\RecommendationEngine\App\Http\Requests\Tenant\Recommendation\DestroyExclusionRequest;
use Modules\RecommendationEngine\App\Http\Requests\Tenant\Recommendation\DestroyPinRequest;
use Modules\RecommendationEngine\App\Http\Requests\Tenant\Recommendation\ListCurationRequest;
use Modules\RecommendationEngine\App\Http\Requests\Tenant\Recommendation\PerformanceRequest;
use Modules\RecommendationEngine\App\Http\Requests\Tenant\Recommendation\StoreExclusionRequest;
use Modules\RecommendationEngine\App\Http\Requests\Tenant\Recommendation\StorePinRequest;

/**
 * Tenant admin curation (pin/exclude) + performance view.
 *
 * tenant_id is resolved from the authenticated tenant-admin guard, never
 * from the request body (Principle I). Permissions are applied per-action
 * via tenantPermission middleware in the route file.
 */
class RecommendationController extends Controller
{
    use ApiResponseTrait;

    protected string $guard = 'tenant-api';

    public function __construct(
        protected RecommendationServiceInterface $recommendationService,
    ) {
        Auth::setDefaultDriver($this->guard);
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public function listExclusions(ListCurationRequest $request): JsonResponse
    {
        $exclusions = $this->recommendationService->listExclusions(
            $this->resolvedTenantId(),
            ApiPagination::limit($request->validated('per_page')),
        );

        return $this->successResponse(
            ['exclusions' => $exclusions->getCollection()->map(fn ($e) => [
                'id' => $e->id,
                'product_id' => $e->product_id,
                'product_name' => $e->product?->name,
                'scope' => $e->scope?->value,
                'scope_label' => $e->scope?->label(),
            ]), 'pagination' => ApiPagination::metadata($exclusions)],
            '',
            200,
        );
    }

    public function storeExclusion(StoreExclusionRequest $request): JsonResponse
    {
        $data = $request->validated();
        $exclusion = $this->recommendationService->exclude(
            (int) $data['product_id'],
            RecommendationExclusionScope::from((int) $data['scope']),
            $this->resolvedTenantId(),
        );

        return $this->successResponse(
            ['id' => $exclusion->id, 'product_id' => $exclusion->product_id, 'scope' => $exclusion->scope?->value, 'tenant_id' => $exclusion->tenant_id],
            __('recommendationengine::app.exclusions.created'),
            201,
        );
    }

    public function destroyExclusion(DestroyExclusionRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->recommendationService->removeExclusion(
            (int) $data['product_id'],
            RecommendationExclusionScope::from((int) $data['scope']),
            $this->resolvedTenantId(),
        );

        return $this->messageResponse(__('recommendationengine::app.exclusions.removed'), true, 200);
    }

    public function storePin(StorePinRequest $request): JsonResponse
    {
        $data = $request->validated();
        $pin = $this->recommendationService->pin(
            (int) $data['product_id'],
            (int) $data['related_product_id'],
            $this->resolvedTenantId(),
            isset($data['placement']) ? RecommendationPlacement::from((int) $data['placement']) : null,
            (int) ($data['sort_order'] ?? 0),
        );

        return $this->successResponse(
            ['id' => $pin->id, 'product_id' => $pin->product_id, 'related_product_id' => $pin->related_product_id, 'tenant_id' => $pin->tenant_id],
            __('recommendationengine::app.pins.created'),
            201,
        );
    }

    public function listPins(ListCurationRequest $request): JsonResponse
    {
        $pins = $this->recommendationService->listPins($this->resolvedTenantId(), ApiPagination::limit($request->validated('per_page')));

        return $this->successResponse([
            'pins' => $pins->getCollection()->map(fn ($pin) => [
                'id' => $pin->id,
                'product_id' => $pin->product_id,
                'product_name' => $pin->product?->name,
                'related_product_id' => $pin->related_product_id,
                'related_product_name' => $pin->relatedProduct?->name,
                'placement' => $pin->placement?->value,
                'sort_order' => $pin->sort_order,
            ]),
            'pagination' => ApiPagination::metadata($pins),
        ]);
    }

    public function destroyPin(DestroyPinRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->recommendationService->unpin(
            (int) $data['product_id'],
            (int) $data['related_product_id'],
            $this->resolvedTenantId(),
            isset($data['placement']) ? RecommendationPlacement::from((int) $data['placement']) : null,
        );

        return $this->messageResponse(__('recommendationengine::app.pins.removed'), true, 200);
    }

    public function performance(PerformanceRequest $request): JsonResponse
    {
        $report = $this->recommendationService->performance(
            $this->resolvedTenantId(), $request->rail(), (int) $request->validated('days', 30),
        );

        return $this->successResponse($report, '', 200);
    }
}
