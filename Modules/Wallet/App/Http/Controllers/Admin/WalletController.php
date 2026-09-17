<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Wallet\App\Contracts\WalletReportingServiceInterface;
use Modules\Wallet\App\DTOs\Lifecycle\WalletAccountStatusCommand;
use Modules\Wallet\App\Http\Requests\Admin\Account\WalletAccountStatusRequest;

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
        $user = $request->user();

        return $this->successResponse(
            $this->reportingService->freeze(new WalletAccountStatusCommand(
                tenantId: (int) $data['tenant_id'],
                accountPublicId: $account,
                reasonCode: $data['reason_code'],
                note: $data['note'] ?? null,
                actorType: $user ? $user::class : null,
                actorId: $user ? (int) $user->id : null,
            )),
            __('wallet::app.account-frozen')
        );
    }

    public function unfreeze(WalletAccountStatusRequest $request, string $account): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();

        return $this->successResponse(
            $this->reportingService->unfreeze(new WalletAccountStatusCommand(
                tenantId: (int) $data['tenant_id'],
                accountPublicId: $account,
                reasonCode: $data['reason_code'],
                note: $data['note'] ?? null,
                actorType: $user ? $user::class : null,
                actorId: $user ? (int) $user->id : null,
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
