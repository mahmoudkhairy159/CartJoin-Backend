<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Controllers\Tenant;

use App\Support\FilterKeys;
use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Wallet\App\Contracts\WalletAccountServiceInterface;
use Modules\Wallet\App\Contracts\WalletReportingServiceInterface;
use Modules\Wallet\App\DTOs\Lifecycle\WalletAccountStatusCommand;
use Modules\Wallet\App\Http\Requests\Tenant\Account\WalletAccountStatusRequest;

/**
 * Tenant-admin Wallet account surface (T055).
 *
 * Owns tenant-scoped account reads and lifecycle commands. Tenant identity
 * comes from the authenticated tenant-api guard only.
 */
final class WalletAccountController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly WalletAccountServiceInterface $accountService,
        private readonly WalletReportingServiceInterface $reportingService,
    ) {
        $this->middleware('auth:tenant-api');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->successResponse(
            $this->accountService->listAccounts($this->tenantId($request), FilterKeys::normalize($request->only(['currency_id', 'currencyId', 'status', 'search', 'page', 'per_page']))),
            __('wallet::app.accounts-retrieved')
        );
    }

    public function show(Request $request, string $account): JsonResponse
    {
        return $this->successResponse(
            $this->accountService->showAccount($this->tenantId($request), $account),
            __('wallet::app.account-retrieved')
        );
    }

    public function ledger(Request $request, string $account): JsonResponse
    {
        return $this->successResponse(
            $this->accountService->showLedger($this->tenantId($request), $account, FilterKeys::normalize($request->only(['entry_type', 'entryType', 'date_from', 'dateFrom', 'date_to', 'dateTo', 'page', 'per_page']))),
            __('wallet::app.ledger-retrieved')
        );
    }

    public function freeze(WalletAccountStatusRequest $request, string $account): JsonResponse
    {
        $data = $request->validated();

        return $this->successResponse(
            $this->reportingService->freeze($this->buildCommand($request, $account, $data)),
            __('wallet::app.account-frozen')
        );
    }

    public function unfreeze(WalletAccountStatusRequest $request, string $account): JsonResponse
    {
        $data = $request->validated();

        return $this->successResponse(
            $this->reportingService->unfreeze($this->buildCommand($request, $account, $data)),
            __('wallet::app.account-unfrozen')
        );
    }

    public function abortClosing(WalletAccountStatusRequest $request, string $account): JsonResponse
    {
        return $this->successResponse($this->reportingService->abortClosing($this->buildCommand($request, $account, $request->validated())));
    }

    public function close(WalletAccountStatusRequest $request, string $account): JsonResponse
    {
        $data = $request->validated();

        return $this->successResponse(
            $this->reportingService->close($this->buildCommand($request, $account, $data)),
            __('wallet::app.account-closed')
        );
    }

    public function beginClosing(WalletAccountStatusRequest $request, string $account): JsonResponse
    {
        $data = $request->validated();

        return $this->successResponse(
            $this->reportingService->beginClosing($this->buildCommand($request, $account, $data)),
            __('wallet::app.account-closing-started')
        );
    }

    private function buildCommand(Request $request, string $account, array $data): WalletAccountStatusCommand
    {
        $user = $request->user();

        return new WalletAccountStatusCommand(
            tenantId: $this->tenantId($request),
            accountPublicId: $account,
            reasonCode: $data['reason_code'],
            note: $data['note'] ?? null,
            actorType: $user ? $user::class : null,
            actorId: $user ? (int) $user->id : null,
        );
    }

    private function tenantId(Request $request): int
    {
        return (int) app(TenantContextInterface::class)->id();
    }
}
