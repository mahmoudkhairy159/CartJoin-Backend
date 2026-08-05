<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Loyalty\App\Contracts\LoyaltyAccountServiceInterface;
use Modules\Loyalty\App\Contracts\LoyaltyReportingServiceInterface;

final class LoyaltyAccountController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly LoyaltyAccountServiceInterface $accounts,
        private readonly LoyaltyReportingServiceInterface $reporting,
    ) {
        Auth::setDefaultDriver('tenant-api');
        $this->middleware('auth:tenant-api');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->successResponse(
            $this->accounts->listAccounts($this->tenantId($request), $request->all(), (int) $request->integer('per_page', 15))
        );
    }

    public function show(Request $request, string $account): JsonResponse
    {
        return $this->successResponse($this->accounts->showAccount($this->tenantId($request), $account));
    }

    public function suspend(Request $request, string $account): JsonResponse
    {
        return $this->successResponse(
            $this->accounts->suspendAccount($this->tenantId($request), (int) Auth::id(), $account, (string) $request->input('reason', ''))
        );
    }

    public function resume(Request $request, string $account): JsonResponse
    {
        return $this->successResponse(
            $this->accounts->resumeAccount($this->tenantId($request), (int) Auth::id(), $account)
        );
    }

    public function liability(Request $request): JsonResponse
    {
        return $this->successResponse($this->reporting->liability($this->tenantId($request)));
    }

    public function aging(Request $request): JsonResponse
    {
        return $this->successResponse($this->reporting->aging($this->tenantId($request), $request->all()));
    }

    public function engagement(Request $request): JsonResponse
    {
        return $this->successResponse($this->reporting->engagement($this->tenantId($request), $request->all()));
    }

    public function reconciliation(Request $request): JsonResponse
    {
        return $this->successResponse($this->reporting->reconciliation($this->tenantId($request)));
    }

    public function storeExport(Request $request): JsonResponse
    {
        return $this->successResponse(
            $this->reporting->requestExport(
                $this->tenantId($request),
                (int) Auth::id(),
                (int) $request->input('report_type', 1),
                $request->except(['report_type'])
            ),
            '',
            202
        );
    }

    public function showExport(Request $request, string $export): JsonResponse
    {
        return $this->successResponse($this->reporting->showExport($this->tenantId($request), $export));
    }

    private function tenantId(Request $request): int
    {
        return (int) $request->user()->tenant_id;
    }
}
