<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Loyalty\App\Contracts\LoyaltyAccountServiceInterface;
use Modules\Loyalty\App\Http\Requests\User\ListTransactionsRequest;

final class LoyaltyController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly LoyaltyAccountServiceInterface $accountService, private readonly TenantContextInterface $context)
    {
        Auth::setDefaultDriver('user-api');
        $this->middleware('auth:user-api');
    }

    public function account(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $userId = (int) $request->user()->id;
        $account = $this->accountService->ownAccount($tenantId, $userId);

        return $this->successResponse($account);
    }

    public function transactions(ListTransactionsRequest $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $userId = (int) $request->user()->id;
        $history = $this->accountService->ownHistory(
            $tenantId,
            $userId,
            $request->filters(),
            (int) $request->validated('per_page', 15)
        );

        return $this->successResponse($history);
    }

    public function expiringPoints(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $userId = (int) $request->user()->id;
        $summary = $this->accountService->ownExpiringPoints($tenantId, $userId);

        return $this->successResponse($summary);
    }

    private function tenantId(Request $request): int
    {
        $tenantId = $this->context->id();
        if ($tenantId === null) {
            abort(422, trans('loyalty::app.tenant_context_required'));
        }

        return $tenantId;
    }
}
