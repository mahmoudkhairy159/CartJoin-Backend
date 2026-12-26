<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Controllers\Admin;

use App\Support\PerPage;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Http\Requests\Admin\ListPaymentsRequest;
use Modules\Payment\App\Http\Resources\Admin\Payment\PaymentCollection;
use Modules\Payment\App\Http\Resources\Admin\Payment\PaymentDetailResource;

class PaymentController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly PaymentServiceInterface $paymentService,
    ) {
        Auth::setDefaultDriver('admin-api');
        $this->middleware('auth:admin-api');
        $this->middleware('permission:payments.transactions.show')->only(['index', 'show']);
    }

    /**
     * Display a cross-tenant listing of payments.
     *
     * Platform admin is genuinely global here: previously this scoped to
     * `X-Tenant-ID` defaulting to 0, which matched no tenant and so always
     * returned an empty page. Narrowing to one tenant is done with the
     * `tenantId` filter, not a header.
     *
     * `order` and `currency` are eager-loaded so every row can name its order
     * and currency without N+1 lookups.
     */
    public function index(ListPaymentsRequest $request): JsonResponse
    {
        $paginator = $this->paymentService->listPaymentsGlobal(
            $request->filters(),
            PerPage::cap($request->validated('per_page')),
        );

        return $this->successResponse(new PaymentCollection($paginator));
    }

    /**
     * Display the specified payment (cross-tenant read).
     *
     * Uses the richer {@see PaymentDetailResource}; the plain
     * {@see PaymentResource} stays the shape for lists and for the copies
     * embedded in `OrderResource`.
     */
    public function show(int $payment): JsonResponse
    {
        return $this->successResponse(
            new PaymentDetailResource($this->paymentService->getPaymentGlobal($payment))
        );
    }
}
