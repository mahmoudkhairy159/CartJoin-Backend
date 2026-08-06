<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Wallet\App\Contracts\WalletReportingServiceInterface;
use Modules\Wallet\App\DTOs\Lifecycle\WalletAccountStatusCommand;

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
            $this->reportingService->platformOverview($request->only(['tenant_id', 'currency_id'])),
            __('wallet::app.overview-retrieved')
        );
    }

    public function cases(Request $request): JsonResponse
    {
        // Admin sees cross-tenant cases via platformOverview-style listing.
        return $this->successResponse(
            $this->reportingService->platformCases($request->only(['status', 'severity', 'case_type', 'page', 'per_page'])),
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

    public function freeze(Request $request, string $account): JsonResponse
    {
        $data = $request->validate([
            'tenant_id' => ['required', 'integer', 'min:1'],
            'reason_code' => ['required', 'string', 'max:64'],
            'note' => ['nullable', 'string'],
        ]);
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

    public function unfreeze(Request $request, string $account): JsonResponse
    {
        $data = $request->validate([
            'tenant_id' => ['required', 'integer', 'min:1'],
            'reason_code' => ['required', 'string', 'max:64'],
            'note' => ['nullable', 'string'],
        ]);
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
}
