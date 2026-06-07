<?php

declare(strict_types=1);

namespace Modules\Driver\App\Support;

use Modules\Driver\App\Enums\DriverLicenseClass;
use Modules\Driver\App\Enums\DriverLicensePlateType;

final class FormatsDriverLicenseFields
{
    /**
     * @return array<int, int>
     */
    public static function formatLicenseClasses(mixed $values): array
    {
        $decoded = self::decodeIntArray($values);
        if ($decoded === []) {
            return [];
        }

        return array_values(array_filter(
            $decoded,
            static fn (int $value): bool => DriverLicenseClass::tryFrom($value) !== null
        ));
    }

    /**
     * @return array<int, array{value: int, label: string}>
     */
    public static function formatPlateTypes(mixed $values): array
    {
        $decoded = self::decodeIntArray($values);
        if ($decoded === []) {
            return [];
        }

        $formatted = [];
        foreach ($decoded as $value) {
            $enum = DriverLicensePlateType::tryFrom((int) $value);
            if ($enum === null) {
                continue;
            }
            $formatted[] = [
                'value' => $enum->value,
                'label' => $enum->label(),
            ];
        }

        return $formatted;
    }

    /**
     * @return array<int, int>
     */
    private static function decodeIntArray(mixed $values): array
    {
        if ($values === null || $values === '') {
            return [];
        }

        if (is_array($values)) {
            return array_values(array_filter(array_map(
                static fn ($v) => is_numeric($v) ? (int) $v : null,
                $values
            ), static fn ($v) => $v !== null));
        }

        if (is_numeric($values)) {
            return [(int) $values];
        }

        if (is_string($values)) {
            $raw = trim($values);
            if ($raw === '') {
                return [];
            }
            if (str_starts_with($raw, '[') && str_ends_with($raw, ']')) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    return array_values(array_filter(array_map('intval', $decoded)));
                }
            }

            $parts = array_map('trim', explode(',', $raw));

            return array_values(array_filter(array_map('intval', $parts)));
        }

        return [];
    }

    /**
     * @return array<int, int>
     */
    public static function normalizePlateTypeInts(mixed $values): array
    {
        $decoded = self::decodeIntArray($values);
        if ($decoded === []) {
            return [];
        }

        return array_values(array_filter(
            $decoded,
            static fn (int $value): bool => DriverLicensePlateType::tryFrom($value) !== null
        ));
    }
}
