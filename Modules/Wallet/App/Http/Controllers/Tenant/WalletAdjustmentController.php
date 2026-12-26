<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Wallet\App\Contracts\WalletAccountServiceInterface;
use Modules\Wallet\App\Contracts\WalletAdjustmentServiceInterface;
use Modules\Wallet\App\DTOs\Adjustment\CreateWalletAdjustmentData;
use Modules\Wallet\App\DTOs\Adjustment\DecideWalletAdjustmentData;
use Modules\Wallet\App\Enums\WalletAdjustmentDirection;
use Modules\Wallet\App\Http\Requests\Tenant\Adjustment\DecideWalletAdjustmentRequest;
use Modules\Wallet\App\Http\Requests\Tenant\Adjustment\ListWalletAdjustmentsRequest;
use Modules\Wallet\App\Http\Requests\Tenant\Adjustment\StoreWalletAdjustmentRequest;
use Modules\Wallet\App\Http\Resources\Tenant\WalletAdjustmentResource;
use Modules\Wallet\App\Support\SourceEventKeyBuilder;

/**
 * Tenant adjustment maker-checker surface (T104 / US4).
 */
final class WalletAdjustmentController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly WalletAdjustmentServiceInterface $adjustmentService,
        private readonly WalletAccountServiceInterface $accountService,
    ) {
        $this->middleware('auth:tenant-api');
    }

    public function index(ListWalletAdjustmentsRequest $request): JsonResponse
    {
        $page = $this->adjustmentService->list($this->tenantId(), $request->validated());
        $page['items'] = WalletAdjustmentResource::collection($page['items'])->resolve($request);

        return $this->successResponse(
            $page,
            __('wallet::app.reconciliation-cases-retrieved')
        );
    }

    public function store(StoreWalletAdjustmentRequest $request, string $account): JsonResponse
    {
        $data = $request->validated();

        $tenantId = $this->tenantId();
        $accountRow = $this->accountService->resolveAccountByPublicId($tenantId, $account);

        $user = $request->user();
        $key = (string) $request->header('Idempotency-Key');
        $payloadHash = SourceEventKeyBuilder::payloadHash(
            "adjust|{$tenantId}|{$account}|{$data['direction']}|{$data['amount']}|{$data['reason_code']}|{$data['note']}"
        );

        $adjustment = $this->adjustmentService->request(new CreateWalletAdjustmentData(
            tenantId: $tenantId,
            walletAccountId: $accountRow['id'],
            currencyId: $accountRow['currency_id'],
            direction: WalletAdjustmentDirection::from((int) $data['direction']),
            amount: $data['amount'],
            reasonCode: $data['reason_code'],
            note: $data['note'],
            idempotencyKey: $key,
            payloadHash: $payloadHash,
            requestedByType: $user ? $user::class : null,
            requestedById: $user ? (int) $user->id : null,
        ));

        return $this->successResponse(['adjustment' => WalletAdjustmentResource::make($adjustment)->resolve($request)], __('wallet::app.adjustment-requested'), 201);
    }

    public function approve(DecideWalletAdjustmentRequest $request, string $adjustment): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();

        $result = $this->adjustmentService->approve(new DecideWalletAdjustmentData(
            tenantId: $this->tenantId(),
            adjustmentPublicId: $adjustment,
            decisionNote: $data['decision_note'],
            decidedByType: $user ? $user::class : null,
            decidedById: $user ? (int) $user->id : null,
        ));

        return $this->successResponse(['adjustment' => WalletAdjustmentResource::make($result)->resolve($request)], __('wallet::app.adjustment-approved'));
    }

    public function reject(DecideWalletAdjustmentRequest $request, string $adjustment): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();

        $result = $this->adjustmentService->reject(new DecideWalletAdjustmentData(
            tenantId: $this->tenantId(),
            adjustmentPublicId: $adjustment,
            decisionNote: $data['decision_note'],
            decidedByType: $user ? $user::class : null,
            decidedById: $user ? (int) $user->id : null,
        ));

        return $this->successResponse(['adjustment' => WalletAdjustmentResource::make($result)->resolve($request)], __('wallet::app.adjustment-rejected'));
    }

    private function tenantId(): int
    {
        return (int) app(TenantContextInterface::class)->id();
    }
}
