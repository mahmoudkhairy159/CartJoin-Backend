<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Support\FilterKeys;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Wallet\App\Contracts\WalletReportingServiceInterface;
use Modules\Wallet\App\Http\Requests\Tenant\Reporting\ResolveWalletCaseRequest;
use Modules\Wallet\App\Http\Requests\Tenant\Reporting\StartWalletReviewRunRequest;
use Modules\Wallet\App\Http\Requests\Tenant\Reporting\WalletCaseCommandRequest;
use Modules\Wallet\App\Http\Requests\Tenant\Reporting\WalletReportRequest;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tenant reporting/export surface (T127 / US6).
 */
final class WalletReportingController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly WalletReportingServiceInterface $reporting,
    ) {
        $this->middleware('auth:tenant-api');
    }

    public function liability(WalletReportRequest $request): JsonResponse
    {
        return $this->successResponse(
            $this->reporting->liability($this->tenantId($request), $request->validated()),
            __('wallet::app.liability-retrieved')
        );
    }

    public function cases(Request $request): JsonResponse
    {
        return $this->successResponse(
            $this->reporting->listCases($this->tenantId($request), FilterKeys::normalize($request->only(['search', 'status', 'severity', 'case_type', 'caseType', 'page', 'per_page']))),
            __('wallet::app.reconciliation-cases-retrieved')
        );
    }

    public function showCase(Request $request, string $case): JsonResponse
    {
        return $this->successResponse(
            $this->reporting->showCase($this->tenantId($request), $case),
            __('wallet::app.reconciliation-case-retrieved')
        );
    }

    public function resolveCase(ResolveWalletCaseRequest $request, string $case): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();

        return $this->successResponse(
            $this->reporting->resolveCase(
                $this->tenantId($request),
                $case,
                $data['resolution_note'],
                $user ? $user::class : null,
                $user ? (int) $user->id : null,
                isset($data['revision']) ? (int) $data['revision'] : null,
                $data['request_key'] ?? null,
            ),
            __('wallet::app.reconciliation-case-resolved')
        );
    }

    public function storeExport(WalletReportRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();

        return $this->successResponse(
            $this->reporting->requestExport($this->tenantId($request), $data['export_type'], $data['filters'] ?? [], $user ? $user::class : null, $user ? (int) $user->id : null),
            __('wallet::app.export-queued'),
            202
        );
    }

    public function showExport(Request $request, string $export): JsonResponse
    {
        return $this->successResponse(
            $this->reporting->showExport($this->tenantId($request), $export),
            __('wallet::app.export-retrieved')
        );
    }

    public function downloadExport(Request $request, string $export): StreamedResponse
    {
        return $this->reporting->downloadExport($this->tenantId($request), $export);
    }

    public function caseCommand(WalletCaseCommandRequest $request, string $case, string $action): JsonResponse
    {
        $actor = $request->user('tenant-api');

        return $this->successResponse($this->reporting->caseCommand($this->tenantId($request), $case, $action, $request->validated(),
            $actor::class, (int) $actor->id), __('wallet::app.reconciliation-case-retrieved'));
    }

    public function listRuns(Request $request): JsonResponse
    {
        return $this->successResponse($this->reporting->listRuns($this->tenantId($request)), __('wallet::app.runs-retrieved'));
    }

    public function showRun(Request $request, string $run): JsonResponse
    {
        return $this->successResponse($this->reporting->showRun($this->tenantId($request), $run, $request->integer('findings_page', 1)), __('wallet::app.runs-retrieved'));
    }

    public function startRun(StartWalletReviewRunRequest $request): JsonResponse
    {
        $data = $request->validated();

        return $this->successResponse($this->reporting->startRun($this->tenantId($request), $data['request_key']), __('wallet::app.run-queued'), 202);
    }

    private function tenantId(Request $request): int
    {
        return (int) app(TenantContextInterface::class)->id();
    }
}
