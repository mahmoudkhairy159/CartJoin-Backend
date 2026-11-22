<?php

declare(strict_types=1);

namespace Modules\Seo\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Seo\App\Contracts\SeoSettingsServiceInterface;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Settings\App\Repositories\TenantSettingRepository;
use Modules\Tenant\App\Models\TenantSetting;

final readonly class SeoSettingsService implements SeoSettingsServiceInterface
{
    public function __construct(
        private TenantSettingServiceInterface $settings,
        private TenantSettingRepository $repository,
        private AuditLogServiceInterface $audit,
    ) {}

    public function get(int $tenantId): TenantSetting
    {
        return $this->settings->findByTenantId($tenantId) ?? $this->settings->provision($tenantId);
    }

    public function update(int $tenantId, array $values, ?Model $actor): TenantSetting
    {
        return DB::transaction(function () use ($tenantId, $values, $actor): TenantSetting {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
            $setting = $this->repository->findByTenantId($tenantId) ?? $this->settings->provision($tenantId);

            if (array_key_exists('seo_sitemap_change_frequency', $values)) {
                $values['seo_sitemap_change_frequency'] ??= 'weekly';
            }
            if (array_key_exists('seo_noindex_out_of_stock', $values)) {
                $values['seo_noindex_out_of_stock'] = (int) (bool) $values['seo_noindex_out_of_stock'];
            }

            $setting->fill($values);
            $changes = [];
            foreach ($setting->getDirty() as $key => $value) {
                if (array_key_exists($key, $values)) {
                    $changes[$key] = ['old' => $setting->getOriginal($key), 'new' => $value];
                }
            }
            if ($changes === []) {
                return $setting;
            }

            $setting->saveOrFail();
            $this->audit->recordTransactional($tenantId, 'seo.settings_changed', $setting, ['changes' => $changes], $actor);

            return $setting;
        }, 3);
    }
}
