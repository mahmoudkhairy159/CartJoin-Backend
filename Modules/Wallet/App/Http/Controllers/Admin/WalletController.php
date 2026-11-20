<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Modules\Wallet\App\Contracts\WalletReportingServiceInterface;
use Modules\Wallet\App\DTOs\Lifecycle\WalletAccountStatusCommand;
use Modules\Wallet\App\Exceptions\WalletNotFoundException;
use Modules\Wallet\App\Http\Requests\Admin\Account\WalletAccountStatusRequest;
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

    public function overview(Request $request): JsonResponse
    {
        return $this->successResponse(
            $this->reportingService->platformOverview($this->withTenantScope($request, ['currency_id'])),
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
     * The aggregate costs roughly ten queries, some of them over
     * `wallet_ledger_entries`, so the whole response is cached on its exact
     * scope for `wallet.insights_cache_ttl_seconds` (mirroring the Dashboard
     * module). `as_of` is computed inside the closure, so the stamp an
     * operator reads is the instant the figures were actually computed, not
     * the instant the cached copy was served.
     *
     * Validation is inline rather than in a FormRequest — there is no model
     * and no filter here, only four scalars — but the 422 body is built by
     * hand to match the platform-wide envelope
     * `{success, statusCode, message, errors}` that
     * `BaseModule\App\Http\Requests\BaseFormRequest::failedValidation()`
     * emits. Laravel's default `{message, errors}` would be a second 422
     * shape on the same guard, and the dashboard branches on `success` and
     * maps field errors off `errors`.
     */
    public function insights(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'tenant_id' => ['nullable', 'integer', 'min:1'],
            'currency_id' => ['nullable', 'integer', 'min:1'],
            'days' => ['nullable', 'integer', 'min:7', 'max:90'],
            'limit' => ['nullable', 'integer', 'min:3', 'max:10'],
        ]);

        if ($validator->fails()) {
            // Shape matches `BaseModule\...\BaseFormRequest::failedValidation()`,
            // the corrected platform-wide error envelope — NOT this module's own
            // FormRequests, which still omit `success` and are the stale outlier
            // (see the note on BaseFormRequest: "422s were the one shape that
            // omitted it, so a client branching on it saw undefined for
            // validation errors alone"). Do not copy the local ones.
            throw new HttpResponseException(response()->json([
                'success' => false,
                'errors' => $validator->errors(),
                'message' => __('wallet::app.validation-error-message'),
                'statusCode' => 422,
            ], 422));
        }

        $validated = $validator->validated();

        $tenantId = isset($validated['tenant_id']) ? (int) $validated['tenant_id'] : null;
        $currencyId = isset($validated['currency_id']) ? (int) $validated['currency_id'] : null;
        $days = isset($validated['days']) ? (int) $validated['days'] : 30;
        $limit = isset($validated['limit']) ? (int) $validated['limit'] : 5;

        $ttl = (int) config('wallet.insights_cache_ttl_seconds', 300);
        $cacheKey = implode('|', ['wallet:insights', $tenantId ?? 0, $currencyId ?? 0, $days, $limit]);

        $payload = Cache::remember($cacheKey, $ttl, function () use ($tenantId, $currencyId, $days, $limit): array {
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

            return [
                'by_currency' => $currencies,
                'by_status' => $statuses,
                'ledger_volume' => $volume,
                'hold_pressure' => $holds,
                'top_balances' => $mixed ? [] : app(WalletTopBalancesQuery::class)->execute($tenantId, $currencyId, $limit),
                'cases' => app(WalletCaseBreakdownQuery::class)->execute($tenantId, $currencyId),
                'as_of' => now()->toIso8601String(),
            ];
        });

        return $this->successResponse($payload, __('wallet::app.overview-insights-retrieved'));
    }

    public function listRuns(Request $request): JsonResponse
    {
        $filters = $this->withTenantScope($request, []);

        return $this->successResponse($this->reportingService->listRuns($filters['tenant_id'] ?? null), __('wallet::app.runs-retrieved'));
    }

    public function showRun(Request $request, string $run): JsonResponse
    {
        $filters = $this->withTenantScope($request, []);

        return $this->successResponse($this->reportingService->showRun($filters['tenant_id'] ?? null, $run, $request->integer('findings_page', 1)), __('wallet::app.runs-retrieved'));
    }

    public function cases(Request $request): JsonResponse
    {
        // Admin sees cross-tenant cases via platformOverview-style listing.
        return $this->successResponse(
            $this->reportingService->platformCases($this->withTenantScope($request, ['search', 'status', 'severity', 'case_type', 'page', 'per_page'])),
            __('wallet::app.reconciliation-cases-retrieved')
        );
    }

    public function showCase(Request $request, string $case): JsonResponse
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

    /**
     * Allowlisted filters plus the optional platform-admin tenant scope.
     * Accepts the dashboard's `tenantId` query key (and the legacy
     * `tenant_id`) and normalises it to `tenant_id` for the reporting service.
     */
    private function withTenantScope(Request $request, array $keys): array
    {
        $filters = $request->only($keys);
        $tenantId = $request->input('tenantId', $request->input('tenant_id'));
        if ($tenantId !== null && $tenantId !== '') {
            $filters['tenant_id'] = (int) $tenantId;
        }

        return $filters;
    }
}
