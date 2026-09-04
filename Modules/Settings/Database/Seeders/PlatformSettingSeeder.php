<?php

declare(strict_types=1);

namespace Modules\Settings\Database\Seeders;

use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\Settings\App\Models\PlatformSetting;
use Modules\Settings\App\Support\SettingsRegistry;

/**
 * Materialises every registered platform key with its registry default.
 *
 * Mirrors CoreConfigSeeder's shape: the registry is the source of truth for
 * a key's type/section/display name, and updateOrCreate keeps re-runs
 * idempotent WITHOUT overwriting a value an admin has already changed —
 * only the metadata is refreshed on an existing row.
 */
class PlatformSettingSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $definitions = SettingsRegistry::all(SettingsRegistry::SCOPE_PLATFORM);
        $created = 0;

        foreach ($definitions as $key => $definition) {
            $existing = PlatformSetting::query()->where('key', $key)->first();

            if ($existing === null) {
                PlatformSetting::create([
                    'key' => $key,
                    'type' => $definition['type'],
                    'section' => $definition['section'],
                    'display_name' => $definition['display_name'] ?? $key,
                    'is_encrypted' => (bool) ($definition['is_encrypted'] ?? false),
                    'value' => $definition['value'] === null ? null : (string) $definition['value'],
                ]);

                $created++;

                continue;
            }

            // Refresh metadata only — an admin-set value is never clobbered.
            $existing->update([
                'type' => $definition['type'],
                'section' => $definition['section'],
                'display_name' => $definition['display_name'] ?? $key,
                'is_encrypted' => (bool) ($definition['is_encrypted'] ?? false),
            ]);
        }

        $this->seedStatistics('PlatformSettingSeeder', [
            'Registered platform keys' => count($definitions),
            'Rows created' => $created,
            'Rows in platform_settings' => PlatformSetting::count(),
        ]);
    }
}
