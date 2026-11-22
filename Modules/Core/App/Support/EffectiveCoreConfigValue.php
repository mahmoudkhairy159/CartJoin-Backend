<?php

declare(strict_types=1);

namespace Modules\Core\App\Support;

use Illuminate\Support\Facades\Validator;
use Modules\Core\App\Enums\ConfigValueType;

final class EffectiveCoreConfigValue
{
    /** @return array{value: string|bool|float|int|null, source: 'platform'|'environment'|'default'} */
    public static function resolve(array $definition, mixed $stored): array
    {
        $type = ConfigValueType::tryFrom((string) ($definition['type'] ?? ''));
        if ($type === null) {
            return ['value' => null, 'source' => 'default'];
        }

        $fallback = isset($definition['fallback_config']) ? config($definition['fallback_config']) : null;
        if (isset($definition['stored_upper_bound']) && is_numeric($stored) && $stored > $definition['stored_upper_bound']) {
            // A bad legacy retention limit must not reduce the protection window.
            $stored = $definition['stored_upper_bound'];
        }

        foreach (['platform' => $stored, 'environment' => $fallback, 'default' => $definition['value'] ?? null] as $source => $raw) {
            $value = self::valid($type, $raw, $definition['validation'] ?? []);
            if ($value !== null) {
                return ['value' => $value, 'source' => $source];
            }
        }

        return ['value' => null, 'source' => 'default'];
    }

    private static function valid(ConfigValueType $type, mixed $raw, array $rules): string|bool|float|int|null
    {
        if (! is_scalar($raw)) {
            return null;
        }

        $wire = match ($type) {
            ConfigValueType::BOOLEAN => match (strtolower(trim((string) (is_bool($raw) ? (int) $raw : $raw)))) {
                'true', 'yes', 'on', '1' => '1',
                'false', 'no', 'off', '0' => '0',
                default => null,
            },
            ConfigValueType::NUMBER => is_numeric($raw) ? (string) $raw : null,
            default => is_string($raw) ? $raw : null,
        };

        if ($wire === null || ($type !== ConfigValueType::FILE && Validator::make(['value' => $wire], ['value' => $rules])->fails())) {
            return null;
        }

        return $type->cast($wire);
    }
}
