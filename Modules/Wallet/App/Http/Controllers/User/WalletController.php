<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Wallet\App\Contracts\WalletAccountServiceInterface;
use Modules\Wallet\App\Contracts\WalletCheckoutInterface;
use Modules\Wallet\App\Http\Requests\User\Account\ListWalletAccountsRequest;
use Modules\Wallet\App\Http\Requests\User\Account\ListWalletLedgerRequest;
use Modules\Wallet\App\Http\Requests\User\Checkout\ApplyWalletRequest;
use Modules\Wallet\App\Http\Requests\User\Checkout\RemoveWalletRequest;
use Modules\Wallet\App\Http\Requests\User\Checkout\WalletPreviewRequest;

/**
 * Customer (user-api) Wallet surface.
 *
 * Owns account balance/history reads and the Wallet cart commands
 * (preview/apply/remove). Tenant identity is resolved from authenticated
 * context only — never from the request body.
 */
final class WalletController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly WalletAccountServiceInterface $accountService,
        private readonly WalletCheckoutInterface $checkout,
    ) {
        $this->middleware('auth:user-api');
        Auth::setDefaultDriver('user-api');
    }

    /**
     * List the authenticated customer's accounts for the resolved tenant.
     */
    public function index(ListWalletAccountsRequest $request): JsonResponse
    {
        $tenantId = $this->resolvedTenantId();
        $userId = (int) $request->user()->id;

        return $this->successResponse(
            $this->accountService->ownAccounts($tenantId, $userId, $request->validated()),
            __('wallet::app.accounts-retrieved')
        );
    }

    /**
     * Show one of the customer's own accounts plus recent ledger entries.
     */
    public function show(Request $request, string $publicId): JsonResponse
    {
        $tenantId = $this->resolvedTenantId();
        $userId = (int) $request->user()->id;

        return $this->successResponse(
            $this->accountService->ownAccount($tenantId, $userId, $publicId),
            __('wallet::app.account-retrieved')
        );
    }

    /**
     * Paginated semantic ledger history for one of the customer's accounts.
     */
    public function ledger(ListWalletLedgerRequest $request, string $publicId): JsonResponse
    {
        $tenantId = $this->resolvedTenantId();
        $userId = (int) $request->user()->id;

        return $this->successResponse(
            $this->accountService->ownLedger($tenantId, $userId, $publicId, $request->validated()),
            __('wallet::app.ledger-retrieved')
        );
    }

    /**
     * Side-effect-free Wallet checkout preview against the active cart.
     */
    public function preview(WalletPreviewRequest $request): JsonResponse
    {
        return $this->successResponse(
            $this->checkout->previewForUser($this->resolvedTenantId(), (int) $request->user()->id, $request->validated()),
            __('wallet::app.preview-retrieved')
        );
    }

    /**
     * Apply (or idempotently replace) Wallet value on the active cart.
     */
    public function apply(ApplyWalletRequest $request): JsonResponse
    {
        return $this->successResponse(
            $this->checkout->applyForUser($this->resolvedTenantId(), (int) $request->user()->id, (string) $request->header('Idempotency-Key'), $request->validated()),
            __('wallet::app.wallet-applied')
        );
    }

    /**
     * Release the customer's active cart Wallet hold idempotently.
     */
    public function remove(RemoveWalletRequest $request): JsonResponse
    {
        return $this->successResponse(
            $this->checkout->removeForUser($this->resolvedTenantId(), (int) $request->user()->id, (string) $request->header('Idempotency-Key'), $request->validated('hold_public_id')),
            __('wallet::app.wallet-removed')
        );
    }

    /**
     * Resolve the tenant context for the user-api surface. The customer guard
     * carries tenant identity via an X-Tenant-ID header (validated), never
     * from the request body.
     */
    private function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(self::class);
        }

        return $tenantId;
    }
}
