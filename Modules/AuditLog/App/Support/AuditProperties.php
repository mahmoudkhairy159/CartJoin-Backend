<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Support;

use Illuminate\Support\Collection;

final class AuditProperties
{
    public static function forRead(mixed $properties): array
    {
        if ($properties instanceof Collection) {
            $properties = $properties->all();
        }

        // Older queued writers sometimes persisted a JSON string inside JSON.
        if (is_array($properties) && count($properties) === 1 && is_string($properties[0] ?? null)) {
            $properties = json_decode($properties[0], true) ?? $properties;
        }

        return self::sanitize($properties);
    }

    public static function sanitize(mixed $properties): array
    {
        if ($properties instanceof Collection) {
            $properties = $properties->all();
        }

        if (! is_array($properties)) {
            return [];
        }

        foreach ($properties as $key => $value) {
            $normalized = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $key));
            if (preg_match('/password|token|secret|credential|apikey|authorization|cookie|otp|cvv/', $normalized)) {
                unset($properties[$key]);
            } elseif (is_array($value) || $value instanceof Collection) {
                $properties[$key] = self::sanitize($value);
            } elseif (! is_scalar($value) && $value !== null) {
                unset($properties[$key]);
            }
        }

        return $properties;
    }
}
