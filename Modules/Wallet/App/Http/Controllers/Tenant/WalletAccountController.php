<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Wallet\App\Contracts\WalletAccountServiceInterface;
use Modules\Wallet\App\Contracts\WalletReportingServiceInterface;
use Modules\Wallet\App\DTOs\Lifecycle\WalletAccountStatusCommand;
use Modules\Wallet\App\Http\Requests\Tenant\Account\ListWalletAccountsRequest;
use Modules\Wallet\App\Http\Requests\Tenant\Account\ListWalletLedgerRequest;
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

    public function index(ListWalletAccountsRequest $request): JsonResponse
    {
        return $this->successResponse(
            $this->accountService->listAccounts($this->tenantId(), $request->validated()),
            __('wallet::app.accounts-retrieved')
        );
    }

    public function show(string $account): JsonResponse
    {
        return $this->successResponse(
            $this->accountService->showAccount($this->tenantId(), $account),
            __('wallet::app.account-retrieved')
        );
    }

    public function ledger(ListWalletLedgerRequest $request, string $account): JsonResponse
    {
        return $this->successResponse(
            $this->accountService->showLedger($this->tenantId(), $account, $request->validated()),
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
            tenantId: $this->tenantId(),
            accountPublicId: $account,
            reasonCode: $data['reason_code'],
            note: $data['note'] ?? null,
            actorType: $user ? $user::class : null,
            actorId: $user ? (int) $user->id : null,
        );
    }

    private function tenantId(): int
    {
        return (int) app(TenantContextInterface::class)->id();
    }
}
