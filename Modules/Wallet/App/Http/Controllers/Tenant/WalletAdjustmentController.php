<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Wallet\App\Contracts\WalletAccountServiceInterface;
use Modules\Wallet\App\Contracts\WalletAdjustmentServiceInterface;
use Modules\Wallet\App\DTOs\Adjustment\CreateWalletAdjustmentData;
use Modules\Wallet\App\DTOs\Adjustment\DecideWalletAdjustmentData;
use Modules\Wallet\App\Enums\WalletAdjustmentDirection;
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

    public function index(Request $request): JsonResponse
    {
        return $this->successResponse(
            $this->adjustmentService->list($this->tenantId($request), $request->only(['status', 'direction', 'page', 'per_page'])),
            __('wallet::app.reconciliation-cases-retrieved')
        );
    }

    public function store(Request $request, string $account): JsonResponse
    {
        $data = $request->validate([
            'direction' => ['required', 'integer', 'in:1,2'],
            'amount' => ['required', 'string'],
            'reason_code' => ['required', 'string', 'max:64'],
            'note' => ['required', 'string'],
        ]);

        $tenantId = $this->tenantId($request);
        $accountRow = $this->accountService->resolveAccountByPublicId($tenantId, $account);

        $user = $request->user();
        $key = $request->header('Idempotency-Key') ?: (string) \Illuminate\Support\Str::uuid();
        $payloadHash = SourceEventKeyBuilder::payloadHash("adjust|{$tenantId}|{$account}|{$data['direction']}|{$data['amount']}");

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

        return $this->successResponse(['adjustment' => $adjustment->toArray()], __('wallet::app.adjustment-requested'), 201);
    }

    public function approve(Request $request, string $adjustment): JsonResponse
    {
        $data = $request->validate(['decision_note' => ['required', 'string']]);
        $user = $request->user();

        $result = $this->adjustmentService->approve(new DecideWalletAdjustmentData(
            tenantId: $this->tenantId($request),
            adjustmentPublicId: $adjustment,
            decisionNote: $data['decision_note'],
            decidedByType: $user ? $user::class : null,
            decidedById: $user ? (int) $user->id : null,
        ));

        return $this->successResponse(['adjustment' => $result->toArray()], __('wallet::app.adjustment-approved'));
    }

    public function reject(Request $request, string $adjustment): JsonResponse
    {
        $data = $request->validate(['decision_note' => ['required', 'string']]);
        $user = $request->user();

        $result = $this->adjustmentService->reject(new DecideWalletAdjustmentData(
            tenantId: $this->tenantId($request),
            adjustmentPublicId: $adjustment,
            decisionNote: $data['decision_note'],
            decidedByType: $user ? $user::class : null,
            decidedById: $user ? (int) $user->id : null,
        ));

        return $this->successResponse(['adjustment' => $result->toArray()], __('wallet::app.adjustment-rejected'));
    }

    private function tenantId(Request $request): int
    {
        return (int) $request->user()->tenant_id;
    }
}
