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
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
use Modules\SettlementPayout\App\Http\Requests\Tenant\ListPayoutHistoryRequest;
use Modules\SettlementPayout\App\DTOs\ManualPayoutData;
use Modules\SettlementPayout\App\DTOs\PayoutEvidenceData;
use Modules\SettlementPayout\App\DTOs\PayoutRecoveryData;
use Modules\SettlementPayout\App\Enums\PayoutEvidenceOutcome;
use Modules\SettlementPayout\App\Http\Requests\Tenant\Payout\CancelPayoutRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\Payout\FailPayoutRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\Payout\HoldPayoutRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\Payout\MarkPayoutOutcomeUnknownRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\Payout\ProcessPayoutRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\Payout\RecordPaidPayoutRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\Payout\RecoverPayoutRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\Payout\VerifyPayoutEvidenceRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\ListPayoutsRequest;
use Modules\SettlementPayout\App\Http\Resources\Tenant\Payout\PayoutCollection;
use Modules\SettlementPayout\App\Http\Resources\Tenant\Payout\PayoutResource;
use Modules\SettlementPayout\App\Http\Resources\FinancePayout\PayoutEventCollection;
use Modules\SettlementPayout\App\Support\PayoutActionKey;

class PayoutController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly SettlementPayoutServiceInterface $service,
    ) {
        Auth::setDefaultDriver('tenant-api');
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:payouts.show')->only(['index', 'show', 'history']);
        $this->middleware('tenantPermission:payouts.update')->only(['markProcessing', 'recordPaid', 'markOutcomeUnknown', 'fail', 'hold', 'release', 'cancel']);
        $this->middleware('tenantPermission:payouts.retry')->only(['retry', 'recover']);
        $this->middleware('tenantPermission:payouts.verify-evidence')->only(['verifyEvidence']);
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

    public function index(ListPayoutsRequest $request): JsonResponse
    {
        $paginator = $this->service->listPayouts(
            $this->resolvedTenantId(),
            $request->filters(),
            (int) $request->validated('per_page', 15),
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
        $actor = Auth::guard('tenant-api')->user();
        $found->setAttribute('can_process', $actor->hasPermission('payouts.update') && $this->service->canProcess($found, (int) $actor->id));

        return $this->successResponse(
            new PayoutResource($found),
            __('settlementpayout::app.payouts.retrieved'),
        );
    }

    public function history(ListPayoutHistoryRequest $request, int $payout): JsonResponse
    {
        $events = $this->service->listPayoutHistory($this->resolvedTenantId(), $payout, (int) $request->validated('per_page', 15));

        return $this->successResponse(new PayoutEventCollection($events));
    }

    public function markProcessing(int $payout, ProcessPayoutRequest $request): JsonResponse
    {
        [$actorId, $actorType] = $this->actor();
        $updated = $this->service->markProcessing(
            $this->resolvedTenantId(),
            $payout,
            PayoutActionKey::fromRequest($request),
            $actorId,
            $actorType,
            $request->validated('bank_account_reference'),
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
            note: $validated['note'] ?? null,
            actorId: $actorId,
            actorType: $actorType,
            idempotencyKey: PayoutActionKey::fromRequest($request),
        ));

        return $this->successResponse(
            new PayoutResource($updated),
            __('settlementpayout::app.payouts.paid'),
        );
    }

    public function markOutcomeUnknown(int $payout, MarkPayoutOutcomeUnknownRequest $request): JsonResponse
    {
        [$actorId, $actorType] = $this->actor();
        $updated = $this->service->markOutcomeUnknown(
            $this->resolvedTenantId(), $payout, PayoutActionKey::fromRequest($request),
            $request->validated('reason'), $actorId, $actorType,
        );

        return $this->successResponse(new PayoutResource($updated), __('settlementpayout::app.payouts.outcome-unknown'));
    }

    public function verifyEvidence(int $payout, VerifyPayoutEvidenceRequest $request): JsonResponse
    {
        [$actorId, $actorType] = $this->actor();
        abort_if($actorId === null || $actorType === null, 401);
        $data = $request->validated();
        $updated = $this->service->verifyEvidence(new PayoutEvidenceData(
            tenantId: $this->resolvedTenantId(),
            payoutId: $payout,
            outcome: $data['outcome'] === 'paid' ? PayoutEvidenceOutcome::PAID : PayoutEvidenceOutcome::NOT_EXECUTED,
            evidenceReference: $data['evidence_reference'],
            bankAccountReference: $data['bank_account_reference'],
            bankTransactionId: $data['bank_transaction_id'] ?? null,
            amount: isset($data['amount']) ? (string) $data['amount'] : null,
            currencyId: isset($data['currency_id']) ? (int) $data['currency_id'] : null,
            destinationReference: $data['destination_reference'] ?? null,
            transferredAt: $data['transferred_at'] ?? null,
            actorId: $actorId,
            actorType: $actorType,
            idempotencyKey: PayoutActionKey::fromRequest($request),
        ));

        return $this->successResponse(new PayoutResource($updated), __('settlementpayout::app.payouts.evidence-verified'));
    }

    public function fail(int $payout, FailPayoutRequest $request): JsonResponse
    {
        [$actorId, $actorType] = $this->actor();
        $validated = $request->validated();

        $updated = $this->service->fail(
            $this->resolvedTenantId(),
            $payout,
            PayoutActionKey::fromRequest($request),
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

    public function retry(int $payout, Request $request): JsonResponse
    {
        [$actorId, $actorType] = $this->actor();
        $updated = $this->service->retry(
            $this->resolvedTenantId(),
            $payout,
            PayoutActionKey::fromRequest($request),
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
            PayoutActionKey::fromRequest($request),
            $actorId,
            $actorType,
        );

        return $this->successResponse(
            new PayoutResource($updated),
            __('settlementpayout::app.payouts.held'),
        );
    }

    public function release(int $payout, Request $request): JsonResponse
    {
        [$actorId, $actorType] = $this->actor();
        $updated = $this->service->release(
            $this->resolvedTenantId(),
            $payout,
            PayoutActionKey::fromRequest($request),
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
            PayoutActionKey::fromRequest($request),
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
            idempotencyKey: PayoutActionKey::fromRequest($request, $validated['idempotency_key'] ?? null),
            actorId: $actorId,
            actorType: $actorType,
        ));

        return $this->successResponse(new PayoutResource($replacement), __('settlementpayout::app.payouts.recovered'));
    }
}
