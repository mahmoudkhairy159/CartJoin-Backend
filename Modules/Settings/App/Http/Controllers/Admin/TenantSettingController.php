<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Modules\Settings\App\Contracts\SettingRevisionReadInterface;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Settings\App\Http\Requests\Admin\Settings\ImportTenantSettingRequest;
use Modules\Settings\App\Http\Requests\Admin\Settings\UpdateTenantSettingRequest;
use Modules\Settings\App\Services\SettingRevisions;
use Modules\Settings\App\resources\Admin\TenantSetting\TenantSettingExportResource;
use Modules\Settings\App\resources\Admin\TenantSetting\TenantSettingResource;

/**
 * Any tenant's settings, Admin surface (REQ-032-002).
 *
 * A Platform Admin is cross-tenant by design, so the target tenant comes from
 * the route segment here — that is the ONE surface where a tenant id is not
 * resolved from the acting principal's own context, because an admin has no
 * tenant of their own. The tenant-api counterpart (Tenant\SettingController)
 * ignores any client-supplied id entirely.
 */
class TenantSettingController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected TenantSettingServiceInterface $tenantSettingService
    ) {
        $this->guard = 'admin-api';
        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:settings.tenant.show'])->only(['show']);
        $this->middleware(['permission:settings.tenant.manage'])->only(['update']);
        $this->middleware(['permission:settings.tenant.export'])->only(['export']);
        $this->middleware(['permission:settings.tenant.import'])->only(['import']);
    }

    public function show(int $id): JsonResponse
    {
        try {
            return app(SettingRevisionReadInterface::class)->read('tenant', $id, function () use ($id): JsonResponse {
                $setting = $this->tenantSettingService->findByTenantId($id);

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

    public function update(UpdateTenantSettingRequest $request, int $id): JsonResponse
    {
        try {
            $diff = $this->tenantSettingService->update($id, $request->validatedSettings(), SettingRevisions::expected($request));

            if ($diff === null) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            return $this->messageResponse(
                __('settings::app.tenant-settings.updated-successfully'),
                true,
                200
            )->header(SettingRevisions::HEADER, (string) app(SettingRevisionReadInterface::class)->current('tenant', $id));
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
     * REQ-032-009 — a portable snapshot of one tenant's settings.
     *
     * Served synchronously rather than through a queued Job: the project rule
     * that exports go to a queue targets bulk row exports (see Tenant's own
     * `TenantsExport`/`ImportTenantsJob`). This is a single row of scalars
     * returned as JSON — there is no file to build and nothing to defer.
     */
    public function export(int $id): JsonResponse
    {
        try {
            $export = $this->tenantSettingService->export($id);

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

    /**
     * REQ-032-009 — apply an exported payload, or clone another tenant's
     * settings, onto this tenant.
     *
     * Admin-only: an import overwrites commercial terms (`payment_gateway`,
     * `vendor_product_auto_publish`) that a tenant admin cannot set one at a
     * time, so allowing it on the tenant surface would be a way around that
     * whitelist.
     */
    public function import(ImportTenantSettingRequest $request, int $id): JsonResponse
    {
        try {
            $settings = $request->settingsToApply();

            // Empty here means the `source_tenant_id` tenant has no settings
            // row — a 404 on the source, not a successful import of nothing.
            if ($settings === []) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            $diff = $this->tenantSettingService->import($id, $settings);

            if ($diff === null) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            return $this->successResponse(
                ['imported_keys' => array_keys($diff)],
                __('settings::app.tenant-settings.imported-successfully')
            );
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
