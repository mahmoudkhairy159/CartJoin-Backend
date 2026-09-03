<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Http\Requests\Tenant\InvoiceSetting\UpdateInvoiceSettingRequest;

class InvoiceSettingsController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly InvoiceServiceInterface $invoiceService,
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:invoice-settings.manage');
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    /**
     * Auto-creates the settings row with column defaults on first read
     * (contracts/endpoints.md).
     */
    public function show(): JsonResponse
    {
        $settings = $this->invoiceService->getOrCreateSettings($this->resolvedTenantId());

        return $this->successResponse(
            $settings,
            __('invoice::app.invoice-settings.retrieved'),
        );
    }

    public function update(UpdateInvoiceSettingRequest $request): JsonResponse
    {
        $settings = $this->invoiceService->updateSettings($this->resolvedTenantId(), $request->validated());

        return $this->successResponse(
            $settings,
            __('invoice::app.invoice-settings.updated'),
        );
    }
}
