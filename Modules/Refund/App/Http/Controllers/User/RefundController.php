<?php

declare(strict_types=1);

namespace Modules\Refund\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Support\PerPage;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Http\Requests\User\ListRefundsRequest;
use Modules\Refund\App\Http\Resources\User\Refund\RefundCollection;
use Modules\Refund\App\Http\Resources\User\Refund\RefundResource;

class RefundController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly RefundServiceInterface $refundService,
    ) {
        Auth::setDefaultDriver('user-api');
        $this->middleware('auth:user-api');
    }

    /**
     * Tenant comes from the authenticated customer's claim — never from an
     * unvalidated X-Tenant-ID header on the user surface.
     */
    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    protected function resolvedUserId(): int
    {
        return (int) Auth::guard('user-api')->id();
    }

    public function index(ListRefundsRequest $request): JsonResponse
    {
        $paginator = $this->refundService->listForUser(
            $this->resolvedUserId(),
            $this->resolvedTenantId(),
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
        $found = $this->refundService->findForUser(
            $this->resolvedUserId(),
            $this->resolvedTenantId(),
            $refund,
        );

        if (! $found) {
            abort(404, __('refund::app.errors.not-found'));
        }

        return $this->successResponse(
            new RefundResource($found),
            __('refund::app.refunds.retrieved'),
        );
    }
}
