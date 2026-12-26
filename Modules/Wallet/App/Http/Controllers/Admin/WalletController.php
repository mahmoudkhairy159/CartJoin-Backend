<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Wallet\App\Contracts\WalletReportingServiceInterface;
use Modules\Wallet\App\DTOs\Lifecycle\WalletAccountStatusCommand;
use Modules\Wallet\App\Exceptions\WalletNotFoundException;
use Modules\Wallet\App\Http\Requests\Admin\Account\WalletAccountStatusRequest;
use Modules\Wallet\App\Http\Requests\Admin\Reporting\ListWalletCasesRequest;
use Modules\Wallet\App\Http\Requests\Admin\Reporting\ListWalletRunsRequest;
use Modules\Wallet\App\Http\Requests\Admin\Reporting\ShowWalletRunRequest;
use Modules\Wallet\App\Http\Requests\Admin\Reporting\WalletOverviewInsightsRequest;
use Modules\Wallet\App\Http\Requests\Admin\Reporting\WalletOverviewRequest;
use Modules\Wallet\App\Queries\WalletAccountStatusBreakdownQuery;
use Modules\Wallet\App\Queries\WalletCaseBreakdownQuery;
use Modules\Wallet\App\Queries\WalletHoldPressureQuery;
use Modules\Wallet\App\Queries\WalletLedgerVolumeQuery;
use Modules\Wallet\App\Queries\WalletLiabilityByCurrencyQuery;
use Modules\Wallet\App\Queries\WalletTopBalancesQuery;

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
    ) {
        $this->middleware('auth:admin-api');
    }

    public function overview(WalletOverviewRequest $request): JsonResponse
    {
        return $this->successResponse(
            $this->reportingService->platformOverview($request->validated()),
            __('wallet::app.overview-retrieved')
        );
    }

    /**
     * Additive companion to `overview` — the shape behind its flat totals.
     *
     * Deliberately a **second endpoint** rather than an extension of
     * `overview`: the two are gated by the same permission and rendered on the
     * same screen, but a deploy skew (new dashboard, old API, or the reverse)
     * then degrades to one failing tile instead of a broken page.
     *
     * Params are read straight off the request, in the snake_case
     * `platformOverview()` already uses — not through an `EloquentFilter`,
     * because there is no model being filtered here.
     *
     * Balances, holds, and case counts are read live. The ledger-volume query
     * caches completed days for this reporting scope.
     */
    public function insights(WalletOverviewInsightsRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $tenantId = isset($validated['tenant_id']) ? (int) $validated['tenant_id'] : null;
        $currencyId = isset($validated['currency_id']) ? (int) $validated['currency_id'] : null;
        $days = isset($validated['days']) ? (int) $validated['days'] : 30;
        $limit = isset($validated['limit']) ? (int) $validated['limit'] : 5;

        $currencies = app(WalletLiabilityByCurrencyQuery::class)->execute($tenantId, $currencyId);
        $mixed = count($currencies) > 1;
        $statuses = app(WalletAccountStatusBreakdownQuery::class)->execute($tenantId, $currencyId);
        $volume = app(WalletLedgerVolumeQuery::class)->execute($tenantId, $currencyId, $days);
        $holds = app(WalletHoldPressureQuery::class)->execute($tenantId, $currencyId);
        if ($mixed) {
            foreach ($statuses as &$row) {
                $row['posted_liability'] = $row['held_amount'] = null;
            }
            unset($row);
            foreach ($volume['buckets'] as &$row) {
                $row['credit_amount'] = $row['debit_amount'] = null;
            }
            unset($row);
            $volume['totals']['credit_amount'] = $volume['totals']['debit_amount'] = $volume['totals']['net_amount'] = null;
            foreach (['active_amount', 'expiring_24h_amount', 'overdue_amount', 'pending_adjustment_amount'] as $field) {
                $holds[$field] = null;
            }
        }

        $payload = [
            'by_currency' => $currencies,
            'by_status' => $statuses,
            'ledger_volume' => $volume,
            'hold_pressure' => $holds,
            'top_balances' => $mixed ? [] : app(WalletTopBalancesQuery::class)->execute($tenantId, $currencyId, $limit),
            'cases' => app(WalletCaseBreakdownQuery::class)->execute($tenantId, $currencyId),
            'as_of' => now()->toIso8601String(),
        ];

        return $this->successResponse($payload, __('wallet::app.overview-insights-retrieved'));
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
