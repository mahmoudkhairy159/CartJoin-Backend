<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Controllers\Admin;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Commission\App\Contracts\CommissionFinanceReportInterface;
use Modules\Commission\App\Contracts\CommissionLedgerServiceInterface;
use Modules\Commission\App\DTOs\CommissionLedgerScope;
use Modules\Commission\App\Http\Requests\Admin\Commission\CommissionReportRequest;
use Modules\Commission\App\Http\Requests\Admin\Commission\ListCommissionDropdownRequest;
use Modules\Commission\App\Http\Requests\Admin\Commission\ListCommissionsRequest;
use Modules\Commission\App\Http\Resources\Admin\Commission\OrderItemCommissionDropdownCollection;
use Modules\Commission\App\Http\Resources\Tenant\Commission\OrderItemCommissionCollection;
use Modules\Commission\App\Http\Resources\Tenant\Commission\OrderItemCommissionResource;

class CommissionController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly CommissionLedgerServiceInterface $ledger)
    {
        Auth::setDefaultDriver('admin-api');
        $this->middleware('auth:admin-api');
        // `listDropdown` is a narrower projection of exactly what `index`
        // already returns, so it reuses `commission.show` rather than minting
        // a new ACL key.
        $this->middleware('permission:commission.show')->only(['index', 'show', 'listDropdown']);
        $this->middleware('permission:commission.report')->only(['reports']);
    }

    public function index(ListCommissionsRequest $request): JsonResponse
    {
        $paginator = $this->ledger->commissions(
            CommissionLedgerScope::platform(),
            $request->validated(),
        );

        return $this->successResponse(
            new OrderItemCommissionCollection($paginator),
            __('commission::app.commissions.list-retrieved'),
        );
    }

    public function listDropdown(ListCommissionDropdownRequest $request): JsonResponse
    {
        $paginator = $this->ledger->dropdown($request->validated());

        return $this->successResponse(new OrderItemCommissionDropdownCollection($paginator));
    }

    public function show(int $commission): JsonResponse
    {
        $found = $this->ledger->find(CommissionLedgerScope::platform(), $commission);
        if (! $found) {
            abort(404, __('commission::app.commissions.not-found'));
        }

        return $this->successResponse(
            new OrderItemCommissionResource($found),
            __('commission::app.commissions.retrieved'),
        );
    }

    public function reports(CommissionReportRequest $request, CommissionFinanceReportInterface $reports): JsonResponse
    {
        $validated = $request->validated();

        return $this->successResponse($reports->forAdmin(
            (int) $validated['tenant_id'],
            $validated['from'] ?? null,
            $validated['to'] ?? null,
        ));
    }
}
