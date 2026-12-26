<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\SettlementPayout\App\Contracts\SellerBalanceServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationRunServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementSettingServiceInterface;
use Modules\SettlementPayout\App\DTOs\SettlementApprovalData;
use Modules\SettlementPayout\App\Support\PayoutActionKey;
use Modules\SettlementPayout\App\DTOs\SettlementGenerationData;
use Modules\SettlementPayout\App\Http\Requests\Tenant\Settlement\AdjustSettlementRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\Settlement\ApproveSettlementRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\Settlement\DisputeSettlementRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\Settlement\GenerateSettlementRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\Settlement\RollForwardSettlementRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\ListSettlementsRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\ListSettlementLinesRequest;
use Modules\SettlementPayout\App\Http\Resources\Tenant\Payout\PayoutResource;
use Modules\SettlementPayout\App\Http\Resources\Tenant\Settlement\SettlementCollection;
use Modules\SettlementPayout\App\Http\Resources\Tenant\Settlement\SettlementGenerationRunResource;
use Modules\SettlementPayout\App\Http\Resources\Admin\Settlement\SettlementLineCollection;
use Modules\SettlementPayout\App\Http\Resources\Tenant\Settlement\SettlementResource;

class SettlementController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly SettlementPayoutServiceInterface $service,
        protected readonly SettlementGenerationServiceInterface $generation,
        protected readonly SettlementSettingServiceInterface $settings,
        protected readonly SellerBalanceServiceInterface $balances,
        protected readonly SettlementGenerationRunServiceInterface $generationRuns,
    ) {
        Auth::setDefaultDriver('tenant-api');
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:settlements.show')->only(['index', 'show', 'lines', 'balance']);
        $this->middleware('tenantPermission:settlements.create')->only(['generate', 'queueGeneration', 'showGenerationRun']);
        $this->middleware('tenantPermission:settlements.approve')->only(['approve']);
        $this->middleware('tenantPermission:settlements.dispute')->only(['dispute']);
        $this->middleware('tenantPermission:settlements.resolve-dispute')->only(['resolveDispute']);
        $this->middleware('tenantPermission:settlements.adjust')->only(['adjust']);
        $this->middleware('tenantPermission:settlements.roll-forward')->only(['rollForward']);
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public function index(ListSettlementsRequest $request): JsonResponse
    {
        $paginator = $this->service->listSettlements(
            $this->resolvedTenantId(),
            $request->filters(),
            (int) $request->validated('per_page', 15),
            // `vendor.translations` — the display name lives in
            // `vendor_translations`, so loading `vendor` alone would N+1.
            ['lines', 'vendor.translations'],
        );

        return $this->successResponse(
            new SettlementCollection($paginator),
            __('settlementpayout::app.settlements.list-retrieved'),
        );
    }

    public function show(int $settlement): JsonResponse
    {
        $found = $this->service->findSettlement($this->resolvedTenantId(), $settlement, ['lines', 'payouts', 'vendor.translations']);
        if (! $found) {
            abort(404, __('settlementpayout::app.errors.settlement-not-found'));
        }
        $found->setAttribute('can_approve', Auth::guard('tenant-api')->user()->hasPermission('settlements.approve')
            && $this->service->canApprove($found));

        return $this->successResponse(
            new SettlementResource($found),
            __('settlementpayout::app.settlements.retrieved'),
        );
    }

    public function balance(int $vendor, int $currency): JsonResponse
    {
        return $this->successResponse(
            $this->balances->show($this->resolvedTenantId(), $vendor, $currency),
            __('settlementpayout::app.settlements.balance-retrieved'),
        );
    }

    public function rollForward(int $settlement, RollForwardSettlementRequest $request): JsonResponse
    {
        $actor = Auth::guard('tenant-api')->user();
        abort_if($actor === null, 401);
        $statement = $this->service->rollForward($this->resolvedTenantId(), $settlement,
            $request->validated('reason'), (int) $actor->id);

        return $this->successResponse(new SettlementResource($statement), __('settlementpayout::app.settlements.balance-rolled-forward'));
    }

    public function generate(GenerateSettlementRequest $request): JsonResponse
    {
        $tenantId = $this->resolvedTenantId();
        $period = $this->settings->resolvePeriodForWindow(
            $tenantId,
            (int) $request->validated('vendor_id'),
            $request->validated('from'),
            $request->validated('to'),
            (int) $request->validated('currency_id'),
        );

        $result = $this->generation->generate(
            new SettlementGenerationData(
                tenantId: $tenantId,
                vendorId: (int) $request->validated('vendor_id'),
                currencyId: (int) $request->validated('currency_id'),
                period: $period,
                scheduled: false,
            )
        );

        if ($result->settlement === null) {
            return $this->messageResponse(
                __('settlementpayout::app.settlements.no-activity'),
                true,
                200,
            );
        }

        return $this->successResponse(
            new SettlementResource($result->settlement),
            __('settlementpayout::app.settlements.generated'),
            201,
        );
    }

    public function queueGeneration(GenerateSettlementRequest $request): JsonResponse
    {
        $run = $this->generationRuns->queue($this->resolvedTenantId(), (int) Auth::guard('tenant-api')->id(),
            (int) $request->validated('vendor_id'), (int) $request->validated('currency_id'),
            $request->validated('from'), $request->validated('to'));

        return $this->successResponse(new SettlementGenerationRunResource($run), statusCode: 202);
    }

    public function showGenerationRun(int $run): JsonResponse
    {
        return $this->successResponse(new SettlementGenerationRunResource($this->generationRuns->show($this->resolvedTenantId(), $run)));
    }

    public function approve(int $settlement, ApproveSettlementRequest $request): JsonResponse
    {
        $user = Auth::guard('tenant-api')->user();

        $payout = $this->service->approve(new SettlementApprovalData(
            tenantId: $this->resolvedTenantId(),
            settlementId: $settlement,
            vendorPayoutAccountId: (int) $request->validated('vendor_payout_account_id'),
            actorId: $user?->id,
            actorType: $user ? get_class($user) : null,
            note: $request->validated('note'),
            idempotencyKey: PayoutActionKey::fromRequest($request),
        ));

        return $this->successResponse(
            (new PayoutResource($payout)),
            __('settlementpayout::app.settlements.approved'),
        );
    }

    public function dispute(int $settlement, DisputeSettlementRequest $request): JsonResponse
    {
        $user = Auth::guard('tenant-api')->user();
        $updated = $this->service->dispute(
            $this->resolvedTenantId(),
            $settlement,
            $request->validated('reason'),
            $user?->id,
            $user ? get_class($user) : null,
        );

        return $this->successResponse(
            new SettlementResource($updated),
            __('settlementpayout::app.settlements.disputed'),
        );
    }

    public function resolveDispute(int $settlement): JsonResponse
    {
        $user = Auth::guard('tenant-api')->user();
        $updated = $this->service->resolveDispute(
            $this->resolvedTenantId(),
            $settlement,
            $user?->id,
            $user ? get_class($user) : null,
        );

        return $this->successResponse(
            new SettlementResource($updated),
            __('settlementpayout::app.settlements.resolved'),
        );
    }

    public function adjust(int $settlement, AdjustSettlementRequest $request): JsonResponse
    {
        $user = Auth::guard('tenant-api')->user();
        $data = $request->validated();

        $adjustment = $this->service->adjust(
            tenantId: $this->resolvedTenantId(),
            settlementId: $settlement,
            amount: $data['amount'],
            reason: $data['reason'],
            idempotencyKey: $data['idempotency_key'],
            actorId: $user?->id,
            actorType: $user ? get_class($user) : null,
            vendorId: isset($data['vendor_id']) ? (int) $data['vendor_id'] : null,
            currencyId: isset($data['currency_id']) ? (int) $data['currency_id'] : null,
        );

        return $this->successResponse(
            ['adjustment_id' => $adjustment->id],
            __($adjustment->wasRecentlyCreated ? 'settlementpayout::app.settlements.adjusted' : 'commission::app.adjustments.already-recorded'),
            $adjustment->wasRecentlyCreated ? 201 : 200,
        );
    }

    public function lines(ListSettlementLinesRequest $request, int $settlement): JsonResponse
    {
        return $this->successResponse(
            new SettlementLineCollection($this->service->listSettlementLines($this->resolvedTenantId(), $settlement,
                $request->filters(), (int) $request->validated('per_page', 15))),
            __('settlementpayout::app.settlements.lines-retrieved'),
        );
    }
}
