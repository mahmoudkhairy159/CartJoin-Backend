<?php

declare(strict_types=1);

namespace Modules\Settings\App\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\Settings\App\Contracts\PlatformSettingRepositoryInterface;
use Modules\Settings\App\Contracts\PlatformSettingServiceInterface;
use Modules\Settings\App\Models\PlatformSetting;
use Modules\Settings\App\Support\SettingsAuditLogger;
use Modules\Settings\App\Support\SettingsRegistry;

/**
 * Platform-scope settings (REQ-032-001, 006, 007, 008).
 *
 * Shared reads use the platform reference cache. Model changes invalidate it after commit.
 */
class PlatformSettingService implements PlatformSettingServiceInterface
{
    public const MASKED = '********';

    public function __construct(
        protected PlatformSettingRepositoryInterface $platformSettingRepository,
        protected SettingsAuditLogger $auditLogger,
        protected ReferenceDataCache $cache,
        protected SettingRevisions $revisions,
    ) {}

    public function all(): array
    {
        return $this->cache->remember('platform-settings', null, 'all', fn (): array => $this->buildAll());
    }

    public function get(string $key): string|bool|float|int|null
    {
        if (! SettingsRegistry::has(SettingsRegistry::SCOPE_PLATFORM, $key)) {
            return null;
        }

        if (SettingsRegistry::isEncrypted($key)) {
            try {
                return $this->readFromDatabase($key);
            } catch (DecryptException) {
                Log::warning('Platform setting credential requires replacement.', ['key' => $key]);

                return null;
            }
        }

        return $this->cache->remember(
            'platform-settings', null, 'setting:'.$key,
            fn () => $this->readFromDatabase($key),
        );
    }

    public function update(array $values, ?int $expectedRevision = null): array
    {
        $diff = [];

        DB::transaction(function () use ($values, $expectedRevision, &$diff): void {
            $head = $this->revisions->lock('platform', null, $expectedRevision);
            $changes = [];
            $redactedKeys = [];
            foreach ($values as $key => $value) {
                if (! SettingsRegistry::has(SettingsRegistry::SCOPE_PLATFORM, $key)) {
                    // Defensive: the Form Request already 422s unknown keys.
                    continue;
                }

                $encrypted = SettingsRegistry::isEncrypted($key);
                // A masked value can be posted by an older dashboard. It is
                // an unchanged placeholder, even when the credential is broken.
                if ($encrypted && $value === self::MASKED) {
                    continue;
                }
                $old = $encrypted ? self::MASKED : $this->readFromDatabase($key);

                $this->platformSettingRepository->upsertKey($key, $value);

                $new = $encrypted ? self::MASKED : $this->castForKey($key, $this->normalizeForKey($key, $value));

                $diff[$key] = ['old' => $old, 'new' => $new];
                if ($encrypted) {
                    $redactedKeys[] = $key;
                } elseif ($old !== $new) {
                    $changes[$key] = $diff[$key];
                }
            }
            $this->revisions->record($head, $changes, $redactedKeys);
        });

        $this->auditLogger->logWrite('platform', null, $diff);

        return $diff;
    }

    public function tenantDefaults(): array
    {
        $defaults = [];

        foreach (SettingsRegistry::tenantProvisioningDefaults() as $tenantKey => $platformKey) {
            $value = $this->get($platformKey);

            if ($value !== null) {
                $defaults[$tenantKey] = $value;
            }
        }

        return $defaults;
    }

    /**
     * Registry definitions merged with persisted values, ready for the API
     * Resource. Encrypted keys carry a mask, never the plaintext — this is
     * enforced here (not only in the Resource) so no future caller can leak it.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function buildAll(): array
    {
        $rows = $this->platformSettingRepository->allKeyed();
        $settings = [];

        foreach (SettingsRegistry::all(SettingsRegistry::SCOPE_PLATFORM) as $key => $definition) {
            $row = $rows->get($key);
            $isEncrypted = SettingsRegistry::isEncrypted($key);
            $secretStatus = $isEncrypted ? $this->secretStatus($row) : null;

            $settings[$key] = [
                'key' => $key,
                'type' => $definition['type'],
                'section' => $definition['section'],
                'display_name' => $definition['display_name'] ?? $key,
                'is_encrypted' => $isEncrypted,
                'source' => $row === null ? 'default' : 'platform',
                'value' => $isEncrypted
                    ? ($secretStatus === 'not_configured' ? null : self::MASKED)
                    : ($row === null ? $this->castForKey($key, $definition['value'] ?? null) : $row->typedValue()),
            ];
            if ($isEncrypted) {
                $settings[$key]['is_configured'] = $secretStatus === 'configured';
                $settings[$key]['secret_status'] = $secretStatus;
            }
        }

        return $settings;
    }

    /**
     * The persisted value for a key, falling back to the registry default.
     * Bypasses the cache — used to read the "old" side of a write diff.
     */
    protected function readFromDatabase(string $key): string|bool|float|int|null
    {
        $row = $this->platformSettingRepository->findByKey($key);

        if ($row !== null) {
            return $row->typedValue();
        }

        $default = SettingsRegistry::get(SettingsRegistry::SCOPE_PLATFORM, $key)['value'] ?? null;

        return $this->castForKey($key, $default === null ? null : (string) $default);
    }

    protected function castForKey(string $key, ?string $raw): string|bool|float|int|null
    {
        return SettingsRegistry::type(SettingsRegistry::SCOPE_PLATFORM, $key)?->cast($raw)
            ?? ($raw === null ? null : (string) $raw);
    }

    /**
     * Inbound API value → the canonical string the column stores. Must match
     * what PlatformSettingRepositoryInterface::upsertKey() persists, or the audit diff's
     * "new" side would disagree with the row.
     */
    protected function normalizeForKey(string $key, mixed $value): ?string
    {
        $type = SettingsRegistry::type(SettingsRegistry::SCOPE_PLATFORM, $key);

        return $type?->normalizeForStorage($value)
            ?? ($value === null ? null : (string) $value);
    }

    private function secretStatus(?PlatformSetting $row): string
    {
        try {
            $value = $row?->value;
        } catch (DecryptException) {
            return 'replacement_required';
        }

        return $value === null || $value === '' ? 'not_configured' : 'configured';
    }
}
