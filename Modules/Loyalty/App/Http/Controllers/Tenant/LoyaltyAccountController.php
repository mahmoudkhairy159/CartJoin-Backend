<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Support\FilterKeys;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Modules\Loyalty\App\Contracts\LoyaltyAccountServiceInterface;
use Modules\Loyalty\App\Contracts\LoyaltyReportingServiceInterface;
use Modules\Loyalty\App\Http\Requests\Tenant\Account\StoreExportRequest;
use Modules\Loyalty\App\Http\Requests\Tenant\Account\SuspendAccountRequest;
use Modules\Loyalty\App\Http\Requests\Tenant\LoyaltyListRequest;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    public function index(LoyaltyListRequest $request): JsonResponse
    {
        return $this->successResponse(
            $this->accounts->listAccounts($this->tenantId($request), FilterKeys::normalize($request->safe()->except(['page', 'per_page'])), (int) $request->integer('per_page', 15))
        );
    }

    public function show(Request $request, string $account): JsonResponse
    {
        return $this->successResponse($this->accounts->showAccount($this->tenantId($request), $account));
    }

    public function suspend(SuspendAccountRequest $request, string $account): JsonResponse
    {
        return $this->successResponse(
            $this->accounts->suspendAccount($this->tenantId($request), (int) Auth::id(), $account, (string) $request->validated('reason'))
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
        return $this->successResponse($this->reporting->aging($this->tenantId($request)));
    }

    public function engagement(Request $request): JsonResponse
    {
        return $this->successResponse($this->reporting->engagement($this->tenantId($request)));
    }

    public function queueReconciliation(Request $request): JsonResponse
    {
        return $this->successResponse($this->reporting->queueReconciliation(
            $this->tenantId($request), 'tenant-api', (int) $request->user()->id,
        ), __('loyalty::app.reconciliation.queued'), 202);
    }

    public function reconciliation(Request $request): JsonResponse
    {
        return $this->successResponse($this->reporting->reconciliation($this->tenantId($request)));
    }

    public function storeExport(StoreExportRequest $request): JsonResponse
    {
        return $this->successResponse(
            $this->reporting->requestExport(
                $this->tenantId($request),
                (int) Auth::id(),
                (int) $request->validated('report_type'),
                $request->validated('filters', [])
            ),
            '',
            202
        );
    }

    public function showExport(Request $request, string $export): JsonResponse
    {
        return $this->successResponse($this->reporting->showExport($this->tenantId($request), $export));
    }

    public function downloadExport(Request $request, string $export): StreamedResponse
    {
        $download = $this->reporting->downloadExport($this->tenantId($request), $export);

        return Storage::disk($download['disk'])->download($download['path'], $download['filename'], [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function tenantId(Request $request): int
    {
        return (int) app(TenantContextInterface::class)->id();
    }
}
