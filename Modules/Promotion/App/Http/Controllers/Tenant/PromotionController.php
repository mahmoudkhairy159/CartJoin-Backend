<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Tenant\TenantResourceIndexRequest;
use Modules\Promotion\App\Contracts\PromotionServiceInterface;
use Modules\Promotion\App\Exceptions\PromotionActivationException;
use Modules\Promotion\App\Exceptions\PromotionOverlapException;
use Modules\Promotion\App\Http\Requests\Tenant\Promotion\StorePromotionRequest;
use Modules\Promotion\App\Http\Requests\Tenant\Promotion\UpdatePromotionRequest;
use Modules\Promotion\App\Models\Promotion;
use Modules\Promotion\App\resources\Tenant\Promotion\PromotionCollection;
use Modules\Promotion\App\resources\Tenant\Promotion\PromotionResource;

class PromotionController extends BaseController
{
    public function __construct(
        protected PromotionServiceInterface $promotionService,
    ) {
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:promotions.show')->only(['index', 'show']);
        $this->middleware('tenantPermission:promotions.create')->only(['store']);
        $this->middleware('tenantPermission:promotions.update')->only(['update', 'activate']);
        $this->middleware('tenantPermission:promotions.destroy')->only(['destroy']);
    }

    protected function getService(): PromotionServiceInterface
    {
        return $this->promotionService;
    }

    protected function resourceClass(): string
    {
        return PromotionResource::class;
    }

    protected function collectionClass(): string
    {
        return PromotionCollection::class;
    }

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'name',
            'type',
            'status',
            'starts_at',
            'ends_at',
            'priority',
        ];
    }

    public const INDEX_FILTERS = ['search', 'status', 'type', 'dateRange'];

    protected function indexFilters(Request $request): array
    {
        // Force the tenant scope onto the listing so a crafted `tenantId`
        // query param cannot widen the view (constitution Principle I).
        return array_merge(
            parent::indexFilters($request),
            ['tenantId' => $this->resolvedTenantId()],
        );
    }

    protected function indexWith(): array
    {
        return ['rules', 'rewards'];
    }

    protected function showWith(): array
    {
        return ['rules', 'rewards'];
    }

    protected function createdMessage(): string
    {
        return __('promotion::app.promotions.create-success');
    }

    protected function updatedMessage(): string
    {
        return __('promotion::app.promotions.update-success');
    }

    protected function deletedMessage(): string
    {
        return __('promotion::app.promotions.delete-success');
    }

    protected function notFoundMessage(): string
    {
        return __('promotion::app.promotions.not-found');
    }

    /**
     * Resolve the tenant id lazily: Laravel builds the controller before the
     * middleware pipeline runs, so the JWT guard may not be resolved in __construct.
     */
    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }

    /**
     * A promotion owned by another tenant is reported as missing, not forbidden
     * (constitution Principle I — cross-tenant → 404, never 403).
     *
     * @throws \Exception
     */
    protected function requireTenantOwnership(int $id): Promotion
    {
        $promotion = $this->promotionService->findOneById($id);

        if ((int) $promotion->tenant_id !== (int) $this->resolvedTenantId()) {
            throw new \Exception(__('promotion::app.promotions.not-found'));
        }

        return $promotion;
    }

    public function index(TenantResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function store(StorePromotionRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function show(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleShow($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function update(UpdatePromotionRequest $request, int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleUpdate($request, $id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleDestroy($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Activate a draft promotion, rejecting overlaps with non-stackable
     * active promotions at the same priority.
     */
    public function activate(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);
            $promotion = $this->promotionService->activate($id);

            return $this->successResponse(
                new PromotionResource($promotion),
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
                'success' => false,
                'statusCode' => 422,
            ], 422);
        } catch (PromotionActivationException $e) {
            // Wrong lifecycle state is a business-rule violation, not a server
            // error — 422 with the same envelope the rest of the surface uses.
            return $this->errorResponse(
                ['status' => $e->getMessage()],
                $e->getMessage(),
                422,
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
