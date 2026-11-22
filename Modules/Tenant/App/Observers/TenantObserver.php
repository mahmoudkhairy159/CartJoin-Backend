<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Observers;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Throwable;

class TenantObserver
{
    public function creating(Tenant $tenant): void
    {
        if (! empty($tenant->code)) {
            return;
        }

        $locale = 'en';
        $nameForCode = null;

        $translation = $tenant->translate($locale, false);
        if ($translation && ! empty($translation->name)) {
            $nameForCode = $translation->name;
        } else {
            $translations = $tenant->getTranslations();
            if (! empty($translations[$locale]['name'])) {
                $nameForCode = $translations[$locale]['name'];
            }
        }

        $tenant->code = $this->generateUniqueCode($nameForCode ?? Str::random(8));
    }

    private function generateUniqueCode(string $code): string
    {
        $baseCode = rtrim(substr(Str::slug($code) ?: 'store', 0, 63), '-');
        $uniqueCode = $baseCode;
        $counter = 1;
        $reserved = ['api', 'www', 'app-cart-join', ...array_keys((array) config('tenancy.storefront_subdomain_aliases'))];

        while (in_array($uniqueCode, $reserved, true)
            || Tenant::withoutActiveScope()->whereRaw('LOWER(code) = ?', [$uniqueCode])->exists()) {
            $suffix = '-'.$counter;
            $uniqueCode = rtrim(substr($baseCode, 0, 63 - strlen($suffix)), '-').$suffix;
            $counter++;
        }

        return $uniqueCode;
    }

    /**
     * Seed a default tenant_settings row from platform defaults (REQ-032-003).
     *
     * Runs synchronously on every Tenant::create() so API consumers and seeders
     * never leave a tenant without settings. Failures are logged, not thrown —
     * a missing row can be backfilled via settings:backfill-tenant-settings.
     */
    public function created(Tenant $tenant): void
    {
        if (! app()->bound(TenantSettingServiceInterface::class)) {
            return;
        }

        try {
            app(TenantSettingServiceInterface::class)->provision((int) $tenant->id);
        } catch (Throwable $e) {
            Log::error('tenant.settings.provision_failed', [
                'tenant_id' => $tenant->id,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
