<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
use Modules\SettlementPayout\App\DTOs\ManualPayoutData;
use Modules\SettlementPayout\App\DTOs\PayoutRecoveryData;
use Modules\SettlementPayout\App\Http\Requests\Tenant\Payout\CancelPayoutRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\Payout\FailPayoutRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\Payout\HoldPayoutRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\Payout\RecordPaidPayoutRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\Payout\RecoverPayoutRequest;
use Modules\SettlementPayout\App\Http\Resources\Tenant\Payout\PayoutCollection;
use Modules\SettlementPayout\App\Http\Resources\Tenant\Payout\PayoutResource;

class PayoutController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly SettlementPayoutServiceInterface $service,
    ) {
        Auth::setDefaultDriver('tenant-api');
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:payouts.show')->only(['index', 'show']);
        $this->middleware('tenantPermission:payouts.update')->only(['markProcessing', 'recordPaid', 'fail', 'hold', 'release', 'cancel']);
        $this->middleware('tenantPermission:payouts.retry')->only(['retry', 'recover']);
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    protected function actor(): array
    {
        $user = Auth::guard('tenant-api')->user();

        return [$user?->id, $user ? get_class($user) : null];
    }

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->service->listPayouts(
            $this->resolvedTenantId(),
            $request->query(),
            (int) $request->get('per_page', 15),
            // `vendor.translations` — the display name lives in
            // `vendor_translations`, so loading `vendor` alone would N+1.
            ['settlement', 'events', 'vendor.translations'],
        );

        return $this->successResponse(
            new PayoutCollection($paginator),
            __('settlementpayout::app.payouts.list-retrieved'),
        );
    }

    public function show(int $payout): JsonResponse
    {
        $found = $this->service->findPayout($this->resolvedTenantId(), $payout, ['settlement', 'events', 'vendor.translations']);
        if (! $found) {
            abort(404, __('settlementpayout::app.errors.payout-not-found'));
        }

        return $this->successResponse(
            new PayoutResource($found),
            __('settlementpayout::app.payouts.retrieved'),
        );
    }

    public function markProcessing(int $payout): JsonResponse
    {
        [$actorId, $actorType] = $this->actor();
        $updated = $this->service->markProcessing(
            $this->resolvedTenantId(),
            $payout,
            'process:'.$payout.':'.Str::uuid()->toString(),
            $actorId,
            $actorType,
        );

        return $this->successResponse(
            new PayoutResource($updated),
            __('settlementpayout::app.payouts.processing'),
        );
    }

    public function recordPaid(int $payout, RecordPaidPayoutRequest $request): JsonResponse
    {
        [$actorId, $actorType] = $this->actor();
        $validated = $request->validated();

        $updated = $this->service->recordPaid(new ManualPayoutData(
            tenantId: $this->resolvedTenantId(),
            payoutId: $payout,
            provider: $validated['provider'],
            transferReference: $validated['transfer_reference'],
            transferredAt: $validated['transferred_at'],
            proofReference: $validated['proof_reference'] ?? null,
            note: $validated['note'] ?? null,
            actorId: $actorId,
            actorType: $actorType,
            idempotencyKey: 'paid:'.$this->resolvedTenantId().':'.$payout.':'.$validated['transfer_reference'],
        ));

        return $this->successResponse(
            new PayoutResource($updated),
            __('settlementpayout::app.payouts.paid'),
        );
    }

    public function fail(int $payout, FailPayoutRequest $request): JsonResponse
    {
        [$actorId, $actorType] = $this->actor();
        $validated = $request->validated();

        $updated = $this->service->fail(
            $this->resolvedTenantId(),
            $payout,
            'fail:'.$payout.':'.Str::uuid()->toString(),
            $validated['failure_code'] ?? null,
            $validated['failure_reason'] ?? null,
            $actorId,
            $actorType,
        );

        return $this->successResponse(
            new PayoutResource($updated),
            __('settlementpayout::app.payouts.failed'),
        );
    }

    public function retry(int $payout): JsonResponse
    {
        [$actorId, $actorType] = $this->actor();
        $updated = $this->service->retry(
            $this->resolvedTenantId(),
            $payout,
            'retry:'.$payout.':'.Str::uuid()->toString(),
            $actorId,
            $actorType,
        );

        return $this->successResponse(
            new PayoutResource($updated),
            __('settlementpayout::app.payouts.retried'),
        );
    }

    public function hold(int $payout, HoldPayoutRequest $request): JsonResponse
    {
        [$actorId, $actorType] = $this->actor();
        $updated = $this->service->hold(
            $this->resolvedTenantId(),
            $payout,
            $request->validated('reason'),
            'hold:'.$payout.':'.Str::uuid()->toString(),
            $actorId,
            $actorType,
        );

        return $this->successResponse(
            new PayoutResource($updated),
            __('settlementpayout::app.payouts.held'),
        );
    }

    public function release(int $payout): JsonResponse
    {
        [$actorId, $actorType] = $this->actor();
        $updated = $this->service->release(
            $this->resolvedTenantId(),
            $payout,
            'release:'.$payout.':'.Str::uuid()->toString(),
            $actorId,
            $actorType,
        );

        return $this->successResponse(
            new PayoutResource($updated),
            __('settlementpayout::app.payouts.released'),
        );
    }

    public function cancel(int $payout, CancelPayoutRequest $request): JsonResponse
    {
        [$actorId, $actorType] = $this->actor();
        $validated = $request->validated();

        $updated = $this->service->cancel(
            $this->resolvedTenantId(),
            $payout,
            'cancel:'.$payout.':'.Str::uuid()->toString(),
            $validated['reason'] ?? null,
            $actorId,
            $actorType,
        );

        return $this->successResponse(
            new PayoutResource($updated),
            __('settlementpayout::app.payouts.cancelled'),
        );
    }

    public function recover(int $payout, RecoverPayoutRequest $request): JsonResponse
    {
        [$actorId, $actorType] = $this->actor();
        $validated = $request->validated();
        $replacement = $this->service->recover(new PayoutRecoveryData(
            tenantId: $this->resolvedTenantId(),
            payoutId: $payout,
            vendorPayoutAccountId: (int) $validated['vendor_payout_account_id'],
            reason: $validated['reason'],
            transferConfirmedAbsent: $request->boolean('transfer_confirmed_absent'),
            idempotencyKey: $validated['idempotency_key'],
            actorId: $actorId,
            actorType: $actorType,
        ));

        return $this->successResponse(new PayoutResource($replacement), __('settlementpayout::app.payouts.recovered'));
    }
}
