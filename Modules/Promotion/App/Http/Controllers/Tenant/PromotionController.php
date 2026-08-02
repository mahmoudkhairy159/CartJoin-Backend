<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Http\Controllers\Tenant;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Promotion\App\Contracts\PromotionServiceInterface;
use Modules\Promotion\App\Exceptions\PromotionOverlapException;
use Modules\Promotion\App\Http\Requests\Tenant\Promotion\StorePromotionRequest;
use Modules\Promotion\App\Http\Requests\Tenant\Promotion\UpdatePromotionRequest;
use Modules\Promotion\App\resources\Tenant\Promotion\PromotionCollection;
use Modules\Promotion\App\resources\Tenant\Promotion\PromotionResource;

class PromotionController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected PromotionServiceInterface $promotionService,
    ) {
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:promotions.show')->only(['index', 'show']);
        $this->middleware('tenantPermission:promotions.create')->only(['store']);
        $this->middleware('tenantPermission:promotions.update')->only(['update', 'activate']);
        $this->middleware('tenantPermission:promotions.destroy')->only(['destroy']);
    }

    public function index(Request $request): JsonResponse
    {
        // Force the tenant scope onto the listing, so a crafted `tenantId`
        // query param cannot widen the view (constitution Principle I).
        $filters = array_merge(
            $request->only(['search', 'status', 'type', 'dateRange']),
            ['tenantId' => $this->resolvedTenantId()],
        );

        $promotions = $this->promotionService->getAll(
            filters: $filters,
            with: ['rules', 'rewards'],
        );

        return $this->successResponse(
            new PromotionCollection($promotions),
            __('promotion::app.promotions.index-success'),
            200,
        );
    }

    /**
     * Resolve the tenant id lazily: Laravel builds the controller before the
     * middleware pipeline runs, so the JWT guard may not be resolved in __construct.
     */
    private function resolvedTenantId(): ?int
    {
        return Auth::guard('tenant-api')->user()?->tenant_id;
    }

    public function store(StorePromotionRequest $request): JsonResponse
    {
        $promotion = $this->promotionService->createOne($request->validated());

        return $this->successResponse(
            new PromotionResource($promotion),
            __('promotion::app.promotions.create-success'),
            201,
        );
    }

    public function show(int $id): JsonResponse
    {
        try {
            $promotion = $this->promotionService->findOneById($id, ['rules', 'rewards']);

            return $this->successResponse(
                new PromotionResource($promotion),
                __('promotion::app.promotions.show-success'),
                200,
            );
        } catch (\Exception $e) {
            return $this->notFoundResponse($e);
        }
    }

    public function update(UpdatePromotionRequest $request, int $id): JsonResponse
    {
        try {
            $this->promotionService->updateOne($request->validated(), $id);

            $promotion = $this->promotionService->findOneById($id, ['rules', 'rewards']);

            return $this->successResponse(
                new PromotionResource($promotion),
                __('promotion::app.promotions.update-success'),
                200,
            );
        } catch (\Exception $e) {
            return $this->notFoundResponse($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->promotionService->deleteOne($id);

            return $this->messageResponse(
                __('promotion::app.promotions.delete-success'),
                200,
            );
        } catch (\Exception $e) {
            return $this->notFoundResponse($e);
        }
    }

    public function activate(int $id): JsonResponse
    {
        try {
            $promotion = $this->promotionService->activate($id);

            return $this->successResponse(
                new PromotionResource($promotion->load(['rules', 'rewards'])),
                __('promotion::app.promotions.activate-success'),
                200,
            );
        } catch (PromotionOverlapException $e) {
            return response()->json([
                'errors' => [
                    'overlap' => $e->getMessage(),
                ],
                'conflicting_promotion' => $e->getConflictingPromotion()->name,
                'message' => __('promotion::app.promotions.overlap-conflict'),
                'statusCode' => 422,
            ], 422);
        } catch (\Exception $e) {
            return $this->notFoundResponse($e);
        }
    }

    /**
     * Map a not-found service exception to a 404 envelope; anything else to 500.
     * Cross-tenant access is surfaced as 404, never 403 (constitution Principle I).
     */
    private function notFoundResponse(\Exception $e): JsonResponse
    {
        if (str_contains(strtolower($e->getMessage()), 'not found')) {
            return $this->errorResponse(
                [],
                $e->getMessage(),
                404,
            );
        }

        return $this->errorResponse(
            [],
            $e->getMessage(),
            500,
        );
    }
}
