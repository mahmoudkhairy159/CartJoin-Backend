<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Commission\App\Contracts\CommissionServiceInterface;
use Modules\Commission\App\Http\Resources\Tenant\Commission\OrderItemCommissionCollection;
use Modules\Commission\App\Http\Resources\Tenant\Commission\OrderItemCommissionResource;
use Modules\Commission\App\Jobs\ExportVendorStatementJob;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Order\App\Models\Order;

class CommissionController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly CommissionServiceInterface $commissionService,
    ) {
        Auth::setDefaultDriver('tenant-api');
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:commission.show')->only(['index', 'show', 'preview', 'export']);
        $this->middleware('tenantPermission:commission.manage')->only(['capture']);
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public function index(Request $request): JsonResponse
    {
        $tenantId = $this->resolvedTenantId();
        $query = OrderItemCommission::where('tenant_id', $tenantId)
            // `vendor.translations` — the display name lives in
            // `vendor_translations`, so loading `vendor` alone would N+1.
            ->with('vendor.translations')
            ->filter($request->query())
            ->orderByDesc('created_at');
        $paginator = $query->paginate((int) $request->get('per_page', 15));

        return $this->successResponse(
            new OrderItemCommissionCollection($paginator),
            __('commission::app.commissions.list-retrieved'),
        );
    }

    public function show(int $commission): JsonResponse
    {
        $found = OrderItemCommission::where('id', $commission)
            ->where('tenant_id', $this->resolvedTenantId())
            ->with('vendor.translations')
            ->first();
        if (! $found) {
            abort(404, __('commission::app.commissions.not-found'));
        }

        return $this->successResponse(
            new OrderItemCommissionResource($found),
            __('commission::app.commissions.retrieved'),
        );
    }

    public function preview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'vendor_id' => ['required', 'integer', 'min:1'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'amount' => ['required', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'tax_amount' => ['nullable', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'currency_id' => ['nullable', 'integer', 'min:1'],
            'shipping_share' => ['nullable', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
        ]);

        $result = $this->commissionService->preview(
            $this->resolvedTenantId(),
            (int) $validated['vendor_id'],
            $validated,
        );

        return $this->successResponse($result, __('commission::app.commissions.preview'));
    }

    public function capture(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_id' => ['required', 'integer', 'min:1'],
        ]);

        $orderId = (int) $validated['order_id'];
        $tenantId = $this->resolvedTenantId();

        // captureForOrder() has no tenant filter of its own — verify the
        // order belongs to the calling tenant here, otherwise a tenant
        // admin could trigger capture against another tenant's order (the
        // written rows would still land under the order's real tenant_id,
        // but the trigger itself must not cross tenants).
        $ownedByTenant = Order::where('id', $orderId)
            ->where('tenant_id', $tenantId)
            ->exists();

        if (! $ownedByTenant) {
            abort(404, __('commission::app.commissions.not-found'));
        }

        $captured = $this->commissionService->captureForOrder($orderId);

        return $this->successResponse(
            ['captured_count' => count($captured)],
            __('commission::app.commissions.capture-started'),
        );
    }

    public function export(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'vendor_id' => ['required', 'integer', 'min:1'],
            'currency_id' => ['required', 'integer', 'min:1'],
            'from' => ['required', 'date'],
            'to' => ['required', 'date'],
        ]);

        $user = Auth::guard('tenant-api')->user();
        ExportVendorStatementJob::dispatch(
            $this->resolvedTenantId(),
            (int) $validated['vendor_id'],
            (int) $validated['currency_id'],
            $validated['from'],
            $validated['to'],
            $user?->id,
            $user ? get_class($user) : null,
        );

        return $this->messageResponse(__('commission::app.commissions.export-queued'), true, 202);
    }
}
