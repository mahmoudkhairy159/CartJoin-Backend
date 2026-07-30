<?php

declare(strict_types=1);

namespace Modules\Settings\App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Settings\App\Contracts\PlatformSettingServiceInterface;
use Modules\Settings\App\Enums\SettingType;
use Modules\Settings\App\Repositories\PlatformSettingRepository;
use Modules\Settings\App\Support\SettingsAuditLogger;
use Modules\Settings\App\Support\SettingsCacheKeys;
use Modules\Settings\App\Support\SettingsRegistry;

/**
 * Platform-scope settings (REQ-032-001, 006, 007, 008).
 *
 * Reads are cache-served and repopulated on miss; writes run in a transaction,
 * record an old/new audit entry per key, and synchronously forget the affected
 * cache keys so a read immediately after a write sees the new value.
 */
class PlatformSettingService implements PlatformSettingServiceInterface
{
    public const MASKED = '********';

    public function __construct(
        protected PlatformSettingRepository $platformSettingRepository,
        protected SettingsAuditLogger $auditLogger,
    ) {}

    public function all(): array
    {
        return Cache::remember(
            SettingsCacheKeys::platformAll(),
            SettingsCacheKeys::TTL_SECONDS,
            fn (): array => $this->buildAll(),
        );
    }

    public function get(string $key): string|bool|float|int|null
    {
        if (! SettingsRegistry::has(SettingsRegistry::SCOPE_PLATFORM, $key)) {
            return null;
        }

        return Cache::remember(
            SettingsCacheKeys::platform($key),
            SettingsCacheKeys::TTL_SECONDS,
            fn () => $this->readFromDatabase($key),
        );
    }

    public function update(array $values): array
    {
        $diff = [];

        DB::transaction(function () use ($values, &$diff): void {
            foreach ($values as $key => $value) {
                if (! SettingsRegistry::has(SettingsRegistry::SCOPE_PLATFORM, $key)) {
                    // Defensive: the Form Request already 422s unknown keys.
                    continue;
                }

                $old = $this->readFromDatabase($key);

                $this->platformSettingRepository->upsertKey($key, $value);

                $new = $this->castForKey($key, $this->normalizeForKey($key, $value));

                $diff[$key] = ['old' => $old, 'new' => $new];
            }
        });

        // Invalidate AFTER commit so a concurrent reader cannot repopulate the
        // cache from an uncommitted read and leave a stale entry behind.
        foreach (array_keys($diff) as $key) {
            Cache::forget(SettingsCacheKeys::platform($key));
        }
        Cache::forget(SettingsCacheKeys::platformAll());

        $this->auditLogger->logWrite('platform', null, $this->redactEncrypted($diff));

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

            $settings[$key] = [
                'key' => $key,
                'type' => $definition['type'],
                'section' => $definition['section'],
                'display_name' => $definition['display_name'] ?? $key,
                'is_encrypted' => $isEncrypted,
                'value' => $isEncrypted
                    ? ($row?->value ? self::MASKED : null)
                    : ($row?->typedValue() ?? $this->castForKey($key, $definition['value'] ?? null)),
            ];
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
     * what PlatformSettingRepository::upsertKey() persists, or the audit diff's
     * "new" side would disagree with the row.
     */
    protected function normalizeForKey(string $key, mixed $value): ?string
    {
        $type = SettingsRegistry::type(SettingsRegistry::SCOPE_PLATFORM, $key);

        return $type?->normalizeForStorage($value)
            ?? ($value === null ? null : (string) $value);
    }

    /**
     * Replace old/new values of encrypted keys with a mask before they reach
     * the audit trail (REQ-032-007 — "encrypted values are redacted").
     *
     * @param  array<string, array{old: mixed, new: mixed}>  $diff
     * @return array<string, array{old: mixed, new: mixed}>
     */
    protected function redactEncrypted(array $diff): array
    {
        foreach ($diff as $key => $change) {
            if (SettingsRegistry::isEncrypted($key)) {
                $diff[$key] = ['old' => self::MASKED, 'new' => self::MASKED];
            }
        }

        return $diff;
    }

    /**
     * Kept for callers that want the declared type of a key without reaching
     * into the registry themselves.
     */
    public function typeOf(string $key): ?SettingType
    {
        return SettingsRegistry::type(SettingsRegistry::SCOPE_PLATFORM, $key);
    }
}
