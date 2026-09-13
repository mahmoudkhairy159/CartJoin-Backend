<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Controllers\Tenant;

use App\Support\FilterKeys;
use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Wallet\App\Contracts\WalletReportingServiceInterface;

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

    public function liability(Request $request): JsonResponse
    {
        return $this->successResponse(
            $this->reporting->liability($this->tenantId($request)),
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

    public function resolveCase(Request $request, string $case): JsonResponse
    {
        $data = $request->validate(['resolution_note' => ['required', 'string']]);
        $user = $request->user();

        return $this->successResponse(
            $this->reporting->resolveCase($this->tenantId($request), $case, $data['resolution_note'], $user ? $user::class : null, $user ? (int) $user->id : null),
            __('wallet::app.reconciliation-case-resolved')
        );
    }

    public function storeExport(Request $request): JsonResponse
    {
        $data = $request->validate([
            'export_type' => ['required', 'string', 'in:ledger,accounts'],
            'filters' => ['nullable', 'array'],
        ]);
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

    public function downloadExport(Request $request, string $export): JsonResponse
    {
        return $this->successResponse(
            $this->reporting->downloadExport($this->tenantId($request), $export),
            __('wallet::app.export-retrieved')
        );
    }

    private function tenantId(Request $request): int
    {
        return (int) app(TenantContextInterface::class)->id();
    }
}
