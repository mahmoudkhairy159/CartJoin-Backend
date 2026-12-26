<?php

declare(strict_types=1);

namespace Modules\Settings\App\Repositories;

use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Core\App\Enums\ConfigValueType;
use Modules\Settings\App\Contracts\PlatformSettingRepositoryInterface;
use Modules\Settings\App\Models\PlatformSetting;
use Modules\Settings\App\Support\SettingsRegistry;

class PlatformSettingRepository extends CustomBaseRepository implements PlatformSettingRepositoryInterface
{
    public function model(): string
    {
        return PlatformSetting::class;
    }

    /**
     * Settings are typed scalars — no file upload pipeline. Without this the
     * inherited createOne/updateOne would look for an 'image' upload.
     */
    protected function fileFields(): array
    {
        return [];
    }

    /**
     * Every persisted row, keyed by setting key.
     *
     * @return Collection<string, PlatformSetting>
     */
    public function allKeyed(): Collection
    {
        return $this->model->newQuery()->get()->keyBy('key');
    }

    public function findByKey(string $key): ?PlatformSetting
    {
        return $this->model->newQuery()->where('key', $key)->first();
    }

    /**
     * Upsert one registered key. The registry — not the caller — supplies
     * `type`, `section`, `display_name` and `is_encrypted`, so a client can
     * never redefine a key's shape through the update payload.
     */
    public function upsertKey(string $key, mixed $value): PlatformSetting
    {
        $definition = SettingsRegistry::get(SettingsRegistry::SCOPE_PLATFORM, $key);

        if ($definition === null) {
            // Unreachable through the HTTP surface (the Form Request rejects
            // unknown keys 422 first); guards direct service/console callers.
            throw new \InvalidArgumentException("Unregistered platform setting key: {$key}");
        }

        $type = ConfigValueType::tryFrom((string) $definition['type']);

        return $this->model->newQuery()->updateOrCreate(
            ['key' => $key],
            [
                'type' => $definition['type'],
                'section' => $definition['section'],
                'display_name' => $definition['display_name'] ?? $key,
                'is_encrypted' => (bool) ($definition['is_encrypted'] ?? false),
                // normalizeForStorage, not a bare (string) cast: `(string) false`
                // is '' in PHP, which would read back as true.
                'value' => $type?->normalizeForStorage($value)
                    ?? ($value === null ? null : (string) $value),
            ],
        );
    }
}
