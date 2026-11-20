<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;
use stdClass;

final class JsonFormData
{
    public static function original(Request $request): ?stdClass
    {
        if (! $request->isJson()) {
            return null;
        }

        $original = json_decode($request->getContent());

        return $original instanceof stdClass ? $original : null;
    }

    /**
     * Restore JSON types erased by PHP's associative request decoding. Use only
     * on validated free-form fields, retaining normalized business inputs.
     *
     * @param  list<string>  $normalizedKeys
     */
    public static function restore(array $validated, mixed $original, array $normalizedKeys = []): array|stdClass
    {
        if (! is_array($original) && ! $original instanceof stdClass) {
            return $validated;
        }

        $originalValues = (array) $original;
        foreach ($validated as $key => $value) {
            if (in_array($key, $normalizedKeys, true)) {
                continue;
            }

            $raw = $originalValues[$key] ?? null;
            if (is_array($value)) {
                $validated[$key] = self::restore($value, $raw);
            } elseif (is_string($raw) && ($value === null || is_string($value))) {
                $validated[$key] = $raw;
            }
        }

        return $original instanceof stdClass && array_is_list($validated)
            ? (object) $validated
            : $validated;
    }
}
