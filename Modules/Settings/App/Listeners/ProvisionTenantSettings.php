<?php

declare(strict_types=1);

namespace Modules\Settings\App\Listeners;

use Illuminate\Support\Facades\Log;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Throwable;

/**
 * Seeds a `tenant_settings` row from platform defaults when a Tenant is
 * created (REQ-032-003).
 *
 * Runs synchronously so the row exists before the creating request returns —
 * a tenant admin logging in immediately after provisioning must not hit a 404
 * on their own settings.
 *
 * Failure here is logged, not thrown: a settings row that can be backfilled
 * (`php artisan settings:backfill-tenant-settings`) is not worth rolling back
 * a successful tenant creation for.
 */
class ProvisionTenantSettings
{
    public function __construct(
        protected TenantSettingServiceInterface $tenantSettingService
    ) {}

    /**
     * @param  array<int, mixed>  $payload  Eloquent model events pass [$model]
     */
    public function handle(string|Tenant $event, array $payload = []): void
    {
        $tenant = $event instanceof Tenant ? $event : ($payload[0] ?? null);

        if (! $tenant instanceof Tenant) {
            return;
        }

        try {
            $this->tenantSettingService->provision((int) $tenant->id);
        } catch (Throwable $e) {
            Log::error('settings.provision_failed', [
                'tenant_id' => $tenant->id,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
