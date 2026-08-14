<?php

declare(strict_types=1);

namespace Modules\Refund\App\Http\Controllers\Admin;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Refund\App\Contracts\RefundServiceInterface;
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

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->refundService->listGlobal(
            $request->query(),
            (int) $request->get('per_page', 15),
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

        return $this->successResponse(
            new RefundResource($found->load(['items', 'statusHistory'])),
            __('refund::app.refunds.retrieved'),
        );
    }
}
