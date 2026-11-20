<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\ApiPagination;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Http\Requests\Tenant\InventoryAdjustment\StoreInventoryAdjustmentRequest;
use Modules\Inventory\App\Models\InventoryAdjustment;
use Modules\Inventory\App\Models\InventoryAdjustmentItem;
use Modules\Inventory\App\resources\Tenant\InventoryAdjustment\InventoryAdjustmentCollection;
use Modules\Inventory\App\resources\Tenant\InventoryAdjustment\InventoryAdjustmentResource;

class InventoryAdjustmentController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly InventoryServiceInterface $inventoryService,
    ) {
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:inventory.adjustments.show')->only(['index', 'show']);
        $this->middleware('tenantPermission:inventory.adjustments.create')->only(['store']);
    }

    public function index(Request $request): JsonResponse
    {
        $tenantId = app(TenantContextInterface::class)->id();
        $filters = array_merge(
            $request->only(['search', 'status', 'locationId', 'dateRange']),
            ['tenantId' => $tenantId]
        );

        $adjustments = InventoryAdjustment::filter($filters)
            ->with(['location.translations', 'items.variant.product.translations'])
            ->paginate(ApiPagination::limit($request->input('perPage', 15)));

        return $this->successResponse(new InventoryAdjustmentCollection($adjustments));
    }

    public function show(int $id): JsonResponse
    {
        $tenantId = app(TenantContextInterface::class)->id();

        // Wrong-tenant reads 404, not 403 (constitution).
        $adjustment = InventoryAdjustment::where('tenant_id', $tenantId)
            ->with(['location.translations', 'items.variant.product.translations'])
            ->findOrFail($id);

        return $this->successResponse(new InventoryAdjustmentResource($adjustment));
    }

    public function store(StoreInventoryAdjustmentRequest $request): JsonResponse
    {
        $tenantId = app(TenantContextInterface::class)->id();
        $user = Auth::guard('tenant-api')->user();
        $location = $this->inventoryService->getDefaultLocation($tenantId);

        $variantIds = collect($request->input('items'))->pluck('variant_id');

        // Tenant can only adjust stock on variants belonging to THIS tenant.
        // Defends against cross-tenant variant injection via `exists:product_variants,id`.
        $ownedCount = DB::table('product_variants')
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $variantIds)
            ->count();

        if ($ownedCount !== $variantIds->count()) {
            // Anti-enumeration (constitution Principle I): a cross-tenant
            // variant is indistinguishable from a missing one — 404, not 403.
            return $this->errorResponse([], __('inventory::app.not-found'), 404);
        }

        $adjustment = DB::transaction(function () use ($request, $tenantId, $user, $location) {
            $adjustment = InventoryAdjustment::create([
                'tenant_id' => $tenantId,
                'location_id' => $location->id,
                'reason' => $request->input('reason'),
                'notes' => $request->input('notes'),
                'created_by_id' => $user->id,
                'created_by_type' => $user->getMorphClass(),
            ]);

            foreach ($request->input('items') as $item) {
                InventoryAdjustmentItem::create([
                    'adjustment_id' => $adjustment->id,
                    'variant_id' => $item['variant_id'],
                    'quantity_change' => $item['quantity_change'],
                ]);
            }

            $this->inventoryService->applyAdjustment($adjustment);

            return $adjustment;
        });

        // Same defect as the Vendor twin: applyAdjustment() transitions
        // `status` on its own locked instance, leaving this one null, and the
        // resource's `$this->status->value` 500s on a successful create.
        $adjustment->refresh()->load(['location.translations', 'items.variant.product.translations']);

        return $this->successResponse(new InventoryAdjustmentResource($adjustment), 201);
    }
}
