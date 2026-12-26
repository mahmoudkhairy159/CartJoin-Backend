<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\SettlementPayout\App\Contracts\SettlementSettingServiceInterface;
use Modules\SettlementPayout\App\Http\Requests\Tenant\SettlementSetting\UpsertSettlementSettingRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\ListSettlementSettingsRequest;
use Modules\SettlementPayout\App\Http\Resources\Tenant\SettlementSetting\SettlementSettingCollection;
use Modules\SettlementPayout\App\Http\Resources\Tenant\SettlementSetting\SettlementSettingResource;

class SettlementSettingController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly SettlementSettingServiceInterface $settingService,
    ) {
        Auth::setDefaultDriver('tenant-api');
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:settlement-settings.show')->only(['show', 'index']);
        $this->middleware('tenantPermission:settlement-settings.update')->only(['upsert']);
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public function index(ListSettlementSettingsRequest $request): JsonResponse
    {
        $paginator = $this->settingService->listForTenant(
            $this->resolvedTenantId(),
            $request->filters(),
            (int) $request->validated('per_page', 15),
            // `vendor.translations` — the display name lives in
            // `vendor_translations`, so loading `vendor` alone would N+1.
            ['vendor.translations'],
        );

        return $this->successResponse(
            new SettlementSettingCollection($paginator),
            __('settlementpayout::app.settings.list-retrieved'),
        );
    }

    public function show(int $vendorId): JsonResponse
    {
        $setting = $this->settingService->get($this->resolvedTenantId(), $vendorId, ['vendor.translations']);
        if ($setting === null) {
            abort(404, __('settlementpayout::app.errors.setting-not-found'));
        }

        return $this->successResponse(
            new SettlementSettingResource($setting),
            __('settlementpayout::app.settings.retrieved'),
        );
    }

    public function upsert(UpsertSettlementSettingRequest $request): JsonResponse
    {
        $setting = $this->settingService->upsert(
            $this->resolvedTenantId(),
            (int) $request->validated('vendor_id'),
            $request->validated(),
        );

        return $this->successResponse(
            new SettlementSettingResource($setting),
            __('settlementpayout::app.settings.saved'),
        );
    }
}
