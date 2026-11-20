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
use Modules\Wallet\App\Http\Requests\User\Checkout\ApplyWalletRequest;
use Modules\Wallet\App\Http\Requests\User\Checkout\WalletPreviewRequest;
use Modules\Wallet\App\Http\Requests\User\Checkout\RemoveWalletRequest;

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
    public function index(Request $request): JsonResponse
    {
        $tenantId = $this->resolvedTenantId($request);
        $userId = (int) $request->user()->id;

        return $this->successResponse(
            $this->accountService->ownAccounts($tenantId, $userId, $request->only(['search', 'currency_id', 'status', 'page', 'per_page'])),
            __('wallet::app.accounts-retrieved')
        );
    }

    /**
     * Show one of the customer's own accounts plus recent ledger entries.
     */
    public function show(Request $request, string $publicId): JsonResponse
    {
        $tenantId = $this->resolvedTenantId($request);
        $userId = (int) $request->user()->id;

        return $this->successResponse(
            $this->accountService->ownAccount($tenantId, $userId, $publicId),
            __('wallet::app.account-retrieved')
        );
    }

    /**
     * Paginated semantic ledger history for one of the customer's accounts.
     */
    public function ledger(Request $request, string $publicId): JsonResponse
    {
        $tenantId = $this->resolvedTenantId($request);
        $userId = (int) $request->user()->id;

        return $this->successResponse(
            $this->accountService->ownLedger($tenantId, $userId, $publicId, $request->only(['entry_type', 'date_from', 'date_to', 'page', 'per_page'])),
            __('wallet::app.ledger-retrieved')
        );
    }

    /**
     * Side-effect-free Wallet checkout preview against the active cart.
     */
    public function preview(WalletPreviewRequest $request): JsonResponse
    {
        return $this->successResponse(
            $this->checkout->previewForUser($this->resolvedTenantId($request), (int) $request->user()->id, $request->validated()),
            __('wallet::app.preview-retrieved')
        );
    }

    /**
     * Apply (or idempotently replace) Wallet value on the active cart.
     */
    public function apply(ApplyWalletRequest $request): JsonResponse
    {
        return $this->successResponse(
            $this->checkout->applyForUser($this->resolvedTenantId($request), (int) $request->user()->id, (string) $request->header('Idempotency-Key'), $request->validated()),
            __('wallet::app.wallet-applied')
        );
    }

    /**
     * Release the customer's active cart Wallet hold idempotently.
     */
    public function remove(RemoveWalletRequest $request): JsonResponse
    {
        return $this->successResponse(
            $this->checkout->removeForUser($this->resolvedTenantId($request), (int) $request->user()->id, (string) $request->header('Idempotency-Key'), $request->validated('hold_public_id')),
            __('wallet::app.wallet-removed')
        );
    }

    /**
     * Resolve the tenant context for the user-api surface. The customer guard
     * carries tenant identity via an X-Tenant-ID header (validated), never
     * from the request body.
     */
    private function resolvedTenantId(Request $request): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(self::class);
        }

        return $tenantId;
    }
}
