<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Wallet\App\Contracts\WalletOverviewServiceInterface;
use Modules\Wallet\App\Contracts\WalletReportingServiceInterface;
use Modules\Wallet\App\DTOs\Lifecycle\WalletAccountStatusCommand;
use Modules\Wallet\App\Exceptions\WalletNotFoundException;
use Modules\Wallet\App\Http\Requests\Admin\Account\WalletAccountStatusRequest;
use Modules\Wallet\App\Http\Requests\Admin\Reporting\ListWalletCasesRequest;
use Modules\Wallet\App\Http\Requests\Admin\Reporting\ListWalletRunsRequest;
use Modules\Wallet\App\Http\Requests\Admin\Reporting\ShowWalletRunRequest;
use Modules\Wallet\App\Http\Requests\Admin\Reporting\WalletOverviewInsightsRequest;
use Modules\Wallet\App\Http\Requests\Admin\Reporting\WalletOverviewRequest;

/**
 * Platform-admin Wallet surface (T056).
 *
 * Aggregate oversight + compliance freeze/unfreeze. Platform identity is
 * cross-tenant; record-level actions require exact account id + reason.
 */
final class WalletController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly WalletReportingServiceInterface $reportingService,
        private readonly WalletOverviewServiceInterface $overview,
    ) {
        $this->middleware('auth:admin-api');
    }

    public function overview(WalletOverviewRequest $request): JsonResponse
    {
        return $this->successResponse(
            $this->overview->platformOverview($request->validated()),
            __('wallet::app.overview-retrieved')
        );
    }

    public function insights(WalletOverviewInsightsRequest $request): JsonResponse
    {
        return $this->successResponse(
            $this->overview->insights($request->validated()),
            __('wallet::app.overview-insights-retrieved')
        );
    }

    public function listRuns(ListWalletRunsRequest $request): JsonResponse
    {
        return $this->successResponse($this->reportingService->listRuns($request->reportingTenant(), (int) $request->validated('page', 1)), __('wallet::app.runs-retrieved'));
    }

    public function showRun(ShowWalletRunRequest $request, string $run): JsonResponse
    {
        return $this->successResponse($this->reportingService->showRun($request->reportingTenant(), $run, (int) $request->validated('findings_page', 1)), __('wallet::app.runs-retrieved'));
    }

    public function cases(ListWalletCasesRequest $request): JsonResponse
    {
        // Admin sees cross-tenant cases via platformOverview-style listing.
        return $this->successResponse(
            $this->reportingService->platformCases($request->validated()),
            __('wallet::app.reconciliation-cases-retrieved')
        );
    }

    public function showCase(string $case): JsonResponse
    {
        return $this->successResponse(
            $this->reportingService->showPlatformCase($case),
            __('wallet::app.reconciliation-case-retrieved')
        );
    }

    public function freeze(WalletAccountStatusRequest $request, string $account): JsonResponse
    {
        $data = $request->validated();
        $tenant = $this->reportingService->platformAccountTenant($account);
        if (isset($data['tenant_id']) && (int) $data['tenant_id'] !== $tenant) {
            throw new WalletNotFoundException;
        }
        $user = $request->user();

        return $this->successResponse(
            $this->reportingService->freeze(new WalletAccountStatusCommand(
                tenantId: $tenant,
                accountPublicId: $account,
                reasonCode: $data['reason_code'],
                note: $data['note'] ?? null,
                actorType: $user ? $user::class : null,
                actorId: $user ? (int) $user->id : null,
                compliance: true,
            )),
            __('wallet::app.account-frozen')
        );
    }

    public function unfreeze(WalletAccountStatusRequest $request, string $account): JsonResponse
    {
        $data = $request->validated();
        $tenant = $this->reportingService->platformAccountTenant($account);
        if (isset($data['tenant_id']) && (int) $data['tenant_id'] !== $tenant) {
            throw new WalletNotFoundException;
        }
        $user = $request->user();

        return $this->successResponse(
            $this->reportingService->unfreeze(new WalletAccountStatusCommand(
                tenantId: $tenant,
                accountPublicId: $account,
                reasonCode: $data['reason_code'],
                note: $data['note'] ?? null,
                actorType: $user ? $user::class : null,
                actorId: $user ? (int) $user->id : null,
                compliance: true,
            )),
            __('wallet::app.account-unfrozen')
        );
    }
}
