<?php

declare(strict_types=1);

namespace Modules\Seo\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Seo\App\Contracts\SeoSettingsServiceInterface;
use Modules\Seo\App\Exceptions\SeoValidationException;
use Modules\Seo\App\Jobs\GenerateSitemapJob;
use Modules\Settings\App\Contracts\TenantSettingRepositoryInterface;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Tenant\App\Models\TenantSetting;

final readonly class SeoSettingsService implements SeoSettingsServiceInterface
{
    public function __construct(
        private TenantSettingServiceInterface $settings,
        private TenantSettingRepositoryInterface $repository,
        private AuditLogServiceInterface $audit,
    ) {}

    public function get(int $tenantId): TenantSetting
    {
        return $this->settings->findByTenantId($tenantId) ?? $this->settings->provision($tenantId);
    }

    public function update(int $tenantId, array $values, ?Model $actor): TenantSetting
    {
        if (array_key_exists('seo_robots_custom', $values)) {
            $values['seo_robots_custom'] = filled($values['seo_robots_custom']) ? $values['seo_robots_custom'] : null;
            $result = $this->validateRobots($values['seo_robots_custom']);
            if (! $result['valid']) {
                throw new SeoValidationException(__('seo::app.robots.invalid'), 'invalid_robots', [
                    'seo_robots_custom' => $result['errors'],
                ]);
            }
        }

        return DB::transaction(function () use ($tenantId, $values, $actor): TenantSetting {
            abort_unless($this->repository->lockTenant($tenantId), 404);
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

            $this->repository->saveSettings($setting);
            $this->audit->recordTransactional($tenantId, 'seo.settings_changed', $setting, ['changes' => $changes], $actor);
            if (isset($changes['seo_noindex_out_of_stock'])) {
                GenerateSitemapJob::dispatch($tenantId)->onQueue('maintenance')->afterCommit();
            }

            return $setting;
        }, 3);
    }

    public function validateRobots(?string $content): array
    {
        $errors = [];
        $warnings = [];
        $hasGroup = false;
        foreach (preg_split('/\R/', $content ?? '') as $index => $line) {
            $line = trim(explode('#', $line, 2)[0]);
            if ($line === '') {
                continue;
            }
            $number = $index + 1;
            if (! preg_match('/^([a-z-]+)\s*:\s*(.*)$/iD', $line, $parts)) {
                $errors[] = __('seo::app.robots.syntax', ['line' => $number]);

                continue;
            }
            $directive = strtolower($parts[1]);
            $value = trim($parts[2]);
            if ($directive === 'user-agent') {
                $hasGroup = preg_match('/^(?:\*|[a-z_-]+)$/iD', $value) === 1;
                if (! $hasGroup) {
                    $errors[] = __('seo::app.robots.agent', ['line' => $number]);
                }
            } elseif (in_array($directive, ['allow', 'disallow'], true)) {
                if (! $hasGroup || ($value !== '' && ! str_starts_with($value, '/'))) {
                    $errors[] = __('seo::app.robots.rule', ['line' => $number]);
                } elseif ($directive === 'disallow' && $value !== '') {
                    $warnings[] = __('seo::app.robots.noindex-blocked', ['line' => $number]);
                }
            } elseif ($directive === 'sitemap') {
                if (! filter_var($value, FILTER_VALIDATE_URL) || ! in_array(parse_url($value, PHP_URL_SCHEME), ['http', 'https'], true)) {
                    $errors[] = __('seo::app.robots.sitemap', ['line' => $number]);
                }
            } else {
                $warnings[] = __('seo::app.robots.unsupported', ['line' => $number, 'directive' => $directive]);
            }
        }

        return ['valid' => $errors === [], 'errors' => $errors, 'warnings' => $warnings];
    }
}
