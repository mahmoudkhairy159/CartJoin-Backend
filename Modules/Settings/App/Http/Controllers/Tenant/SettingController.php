<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Modules\Currency\App\Contracts\CurrencyServiceInterface;
use Modules\Currency\App\resources\Admin\Currency\CurrencyDropdownCollection;
use Modules\Settings\App\Contracts\SettingRevisionReadInterface;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Settings\App\Http\Requests\Tenant\Settings\ListCurrencyOptionsRequest;
use Modules\Settings\App\Http\Requests\Tenant\Settings\UpdateTenantSettingRequest;
use Modules\Settings\App\Services\SettingRevisions;
use Modules\Settings\App\resources\Admin\TenantSetting\TenantSettingExportResource;
use Modules\Settings\App\resources\Tenant\TenantSetting\TenantSettingResource;

/**
 * The acting tenant's OWN settings (REQ-032-002).
 *
 * There is no {id} route segment and no `tenant_id` body field on this
 * surface: the tenant is resolved from the JWT every time, so cross-tenant
 * access is not "rejected" — it is unrepresentable. A tenant admin whose row
 * is missing gets a 404 (never an implicit create), which is also the shape a
 * cross-tenant probe would see.
 *
 * tenant_id is read lazily per action rather than cached in the constructor:
 * Laravel instantiates controllers declaring `$this->middleware()` once early
 * to gather the middleware list, before the auth pipeline runs (the bug found
 * post-merge in 030-vendor-audit).
 */
class SettingController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected TenantSettingServiceInterface $tenantSettingService
    ) {
        $this->guard = 'tenant-api';
        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:settings.show'])->only(['show', 'currencyOptions']);
        $this->middleware(['tenantPermission:settings.manage'])->only(['update']);
        $this->middleware(['tenantPermission:settings.export'])->only(['export']);
    }

    protected function tenantId(): ?int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        return $tenantId === null ? null : (int) $tenantId;
    }

    public function show(): JsonResponse
    {
        try {
            $tenantId = $this->tenantId();

            if ($tenantId === null) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            return app(SettingRevisionReadInterface::class)->read('tenant', $tenantId, function () use ($tenantId): JsonResponse {
                $setting = $this->tenantSettingService->findByTenantId($tenantId);

                return $setting === null
                    ? $this->errorResponse([], __('basemodule::app.not-found'), 404)
                    : $this->successResponse(new TenantSettingResource($setting));
            });
        } catch (ValidationException $e) {
            return $this->errorResponse($e->errors(), $e->getMessage(), 422);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function currencyOptions(ListCurrencyOptionsRequest $request, CurrencyServiceInterface $currencies): JsonResponse
    {
        $filters = ['isActive' => 1];
        $search = $request->validated('search');
        if (is_string($search) && trim($search) !== '') {
            $filters['search'] = trim($search);
        }

        $options = $currencies->listDropdown(
            filters: $filters,
            with: ['translations'],
            selected: ['id', 'code', 'symbol'],
            perPage: min((int) $request->validated('per_page', 100), 1000),
        );

        return $this->successResponse(new CurrencyDropdownCollection($options));
    }

    public function update(UpdateTenantSettingRequest $request): JsonResponse
    {
        try {
            $tenantId = $this->tenantId();

            if ($tenantId === null) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            $diff = $this->tenantSettingService->update($tenantId, $request->validatedSettings(), SettingRevisions::expected($request));

            if ($diff === null) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            return $this->messageResponse(
                __('settings::app.tenant-settings.updated-successfully'),
                true,
                200
            )->header(SettingRevisions::HEADER, (string) app(SettingRevisionReadInterface::class)->current('tenant', $tenantId));
        } catch (HttpResponseException $e) {
            throw $e;
        } catch (ValidationException $e) {
            return $this->errorResponse($e->errors(), $e->getMessage(), 422);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * REQ-032-009 — export the acting tenant's OWN settings.
     *
     * Export is offered here but import is not: an import overwrites keys a
     * tenant admin is not allowed to write individually, so exposing it on
     * this surface would be a bypass of the `tenant_writable` whitelist. A
     * tenant admin can take a snapshot; only a platform admin can apply one.
     */
    public function export(): JsonResponse
    {
        try {
            $tenantId = $this->tenantId();

            if ($tenantId === null) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            $export = $this->tenantSettingService->export($tenantId);

            if ($export === null) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            return $this->successResponse(new TenantSettingExportResource($export));
        } catch (ValidationException $e) {
            return $this->errorResponse($e->errors(), $e->getMessage(), 422);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
