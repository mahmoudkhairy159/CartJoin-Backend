<?php

declare(strict_types=1);

namespace Modules\Refund\App\Http\Controllers\Admin;

use App\Support\PerPage;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Http\Requests\Admin\ListRefundsRequest;
use Modules\Refund\App\Http\Resources\Admin\Refund\RefundCollection;
use Modules\Refund\App\Http\Resources\Admin\Refund\RefundResource;

class RefundController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly RefundServiceInterface $refundService,
    ) {
        Auth::setDefaultDriver('admin-api');
        $this->middleware('auth:admin-api');
        $this->middleware('permission:refunds.show')->only(['index', 'show']);
    }

    public function index(ListRefundsRequest $request): JsonResponse
    {
        $paginator = $this->refundService->listGlobal(
            $request->filters(),
            PerPage::cap($request->validated('per_page')),
        );

        return $this->successResponse(
            new RefundCollection($paginator),
            __('refund::app.refunds.list-retrieved'),
        );
    }

    public function show(int $refund): JsonResponse
    {
        $found = $this->refundService->findGlobal($refund);

        if (! $found) {
            abort(404, __('refund::app.errors.not-found'));
        }

        // No ->load() here on purpose: RefundRepository::findGlobal() already
        // eager-loads every relation the resource embeds (order, invoice via
        // the order, payment, tenant, currency, actors, items, history).
        // Re-loading them here would re-query the same rows.
        return $this->successResponse(
            new RefundResource($found),
            __('refund::app.refunds.retrieved'),
        );
    }
}
