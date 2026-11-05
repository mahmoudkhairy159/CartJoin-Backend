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
use Modules\SettlementPayout\App\Contracts\SettlementGenerationServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementSettingServiceInterface;
use Modules\SettlementPayout\App\DTOs\SettlementApprovalData;
use Modules\SettlementPayout\App\DTOs\SettlementGenerationData;
use Modules\SettlementPayout\App\Http\Requests\Tenant\Settlement\AdjustSettlementRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\Settlement\ApproveSettlementRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\Settlement\DisputeSettlementRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\Settlement\ExportSettlementRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\Settlement\GenerateSettlementRequest;
use Modules\SettlementPayout\App\Http\Resources\Tenant\Payout\PayoutResource;
use Modules\SettlementPayout\App\Http\Resources\Tenant\Settlement\SettlementCollection;
use Modules\SettlementPayout\App\Http\Resources\Tenant\Settlement\SettlementResource;
use Modules\SettlementPayout\App\Jobs\ExportSettlementStatementJob;

class SettlementController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly SettlementPayoutServiceInterface $service,
        protected readonly SettlementGenerationServiceInterface $generation,
        protected readonly SettlementSettingServiceInterface $settings,
    ) {
        Auth::setDefaultDriver('tenant-api');
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:settlements.show')->only(['index', 'show']);
        $this->middleware('tenantPermission:settlements.create')->only(['generate']);
        $this->middleware('tenantPermission:settlements.approve')->only(['approve']);
        $this->middleware('tenantPermission:settlements.dispute')->only(['dispute']);
        $this->middleware('tenantPermission:settlements.resolve-dispute')->only(['resolveDispute']);
        $this->middleware('tenantPermission:settlements.adjust')->only(['adjust']);
        $this->middleware('tenantPermission:settlements.export')->only(['export']);
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->service->listSettlements(
            $this->resolvedTenantId(),
            $request->query(),
            (int) $request->get('per_page', 15),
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

        return $this->successResponse(
            new SettlementResource($found),
            __('settlementpayout::app.settlements.retrieved'),
        );
    }

    public function generate(GenerateSettlementRequest $request): JsonResponse
    {
        $tenantId = $this->resolvedTenantId();
        $period = $this->settings->resolvePeriodForWindow(
            $tenantId,
            (int) $request->validated('vendor_id'),
            $request->validated('from'),
            $request->validated('to'),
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
            idempotencyKey: 'approve:'.$this->resolvedTenantId().':'.$settlement.':'.Str::uuid()->toString(),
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
        // The adjustment itself is vendor/currency-scoped, not settlement-scoped
        // — a late correction never rewrites a closed statement, it lands in a
        // future period (BR-SP-005). The path parameter still identifies which
        // statement the finance admin was reviewing when they made the call, so
        // it must resolve within the tenant's own scope like every other
        // settlement resource — otherwise a settlement id belonging to another
        // tenant could be supplied here with no isolation check at all.
        $found = $this->service->findSettlement($this->resolvedTenantId(), $settlement);
        if (! $found) {
            abort(404, __('settlementpayout::app.errors.settlement-not-found'));
        }

        $user = Auth::guard('tenant-api')->user();

        $adjustment = $this->service->adjust(
            $this->resolvedTenantId(),
            (int) $request->validated('vendor_id'),
            (int) $request->validated('currency_id'),
            $request->validated('amount'),
            $request->validated('reason'),
            $user?->id,
            $user ? get_class($user) : null,
        );

        return $this->successResponse(
            ['adjustment_id' => $adjustment?->id],
            __('settlementpayout::app.settlements.adjusted'),
            201,
        );
    }

    public function export(ExportSettlementRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = Auth::guard('tenant-api')->user();
        ExportSettlementStatementJob::dispatch(
            $this->resolvedTenantId(),
            (int) $validated['vendor_id'],
            (int) $validated['currency_id'],
            $validated['from'],
            $validated['to'],
            $user?->id,
            $user ? get_class($user) : null,
        );

        return $this->messageResponse(__('settlementpayout::app.settlements.export-queued'), true, 202);
    }
}
