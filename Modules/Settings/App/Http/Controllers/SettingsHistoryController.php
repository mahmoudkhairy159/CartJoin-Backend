<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Controllers;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Modules\Core\App\Contracts\CoreConfigServiceInterface;
use Modules\Core\App\Http\Requests\Admin\CoreConfig\UpdateCoreConfigRequest;
use Modules\Settings\App\Contracts\PlatformSettingServiceInterface;
use Modules\Settings\App\Contracts\SettingRevisionReadInterface;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Settings\App\Http\Requests\Admin\Settings\UpdatePlatformSettingRequest;
use Modules\Settings\App\Http\Requests\Admin\Settings\UpdateTenantSettingRequest as UpdateAdminTenantSettingRequest;
use Modules\Settings\App\Http\Requests\Tenant\Settings\UpdateTenantSettingRequest;
use Modules\Settings\App\Services\SettingRevisions;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Storefront\App\Http\Requests\Tenant\Storefront\UpdateStorefrontSettingsRequest;

final class SettingsHistoryController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly SettingRevisionReadInterface $revisions,
        private readonly TenantSettingServiceInterface $tenantSettings,
    ) {}

    public function index(Request $request): JsonResponse
    {
        [$group, $tenantId, $tenantStaff] = $this->scope($request);

        return $this->revisions->read($group, $tenantId, fn () => $this->successResponse(
            $this->revisions->history($group, $tenantId, $tenantStaff)
        ))->header('Cache-Control', 'private, no-store');
    }

    public function restore(Request $request): JsonResponse
    {
        [$group, $tenantId, $tenantStaff] = $this->scope($request);
        $revision = SettingRevisions::expected($request, required: true);
        $previous = $this->revisions->previousValues($group, $tenantId, (int) $request->route('change'), $tenantStaff);
        if ($previous === []) {
            return $this->errorResponse([], __('settings::app.revisions.cannot-restore'), 422);
        }

        $values = $this->validatedValues($request, $group, $tenantStaff, $previous);
        match ($group) {
            'platform' => app(PlatformSettingServiceInterface::class)->update($values, $revision),
            'core' => app(CoreConfigServiceInterface::class)->updateConfigs($values, $revision),
            'tenant' => $this->tenantSettings->update($tenantId, $values, $revision),
            'storefront' => app(StorefrontSettingsServiceInterface::class)->update($values, $tenantId, $revision),
        };

        return $this->messageResponse(__('settings::app.revisions.restored'), true, 200)
            ->header(SettingRevisions::HEADER, (string) $this->revisions->current($group, $tenantId));
    }

    private function scope(Request $request): array
    {
        $group = (string) $request->route('settings_group');
        $tenantStaff = $request->routeIs('tenant-api.*');
        $tenantId = $tenantStaff
            ? app(TenantContextInterface::class)->id()
            : ($group === 'tenant' ? (int) $request->route('id') : null);

        if (in_array($group, ['tenant', 'storefront'], true)) {
            abort_if(! $tenantId, 404);
            abort_if($group === 'tenant' && $this->tenantSettings->findByTenantId($tenantId) === null, 404);
        }

        return [$group, $tenantId, $tenantStaff];
    }

    private function validatedValues(Request $request, string $group, bool $tenantStaff, array $previous): array
    {
        // Restore passes through the same authorization and validators as a
        // normal write, including shipping origin and homepage relationships.
        $form = match ($group) {
            'platform' => new UpdatePlatformSettingRequest,
            'core' => new UpdateCoreConfigRequest,
            'tenant' => $tenantStaff ? new UpdateTenantSettingRequest : new UpdateAdminTenantSettingRequest,
            'storefront' => new UpdateStorefrontSettingsRequest,
        };
        FormRequest::createFrom($request, $form);
        $form->setJson(clone $request->json());
        $form->query->replace([]);
        $form->files->replace([]);
        $form->replace($previous);
        $form->setContainer(app())->setRedirector(app(Redirector::class))->validateResolved();

        return $form->validated();
    }
}
