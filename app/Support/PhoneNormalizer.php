<?php

declare(strict_types=1);

namespace App\Support;

class PhoneNormalizer
{
    /**
     * Normalize phone numbers for supported markets.
     *
     * Returns digits-only E.164 without the leading '+' (e.g. 2010..., 9665...),
     * to match existing DB conventions in this codebase.
     */
    public static function normalizePhone(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $sanitized = preg_replace('/\s+/', '', trim($value));
        if ($sanitized === '') {
            return null;
        }

        // An email or username containing digits must never resolve another
        // actor's phone identity. Accept phone formatting only before stripping it.
        if (preg_match('/^\+?[\d().-]+$/', $sanitized) !== 1) {
            return null;
        }

        // Keep digits only, but allow a leading '+'
        $sanitized = ltrim($sanitized, '+');
        $digits = preg_replace('/\D+/', '', $sanitized);
        if ($digits === '') {
            return null;
        }

        // Egypt: 010xxxxxxxx -> 2010xxxxxxxx
        if (preg_match('/^0\d{10}$/', $digits) === 1 && str_starts_with($digits, '01')) {
            $digits = '2'.$digits;
        }

        // Saudi: 05xxxxxxxx -> 9665xxxxxxxx
        if (preg_match('/^0\d{9}$/', $digits) === 1 && str_starts_with($digits, '05')) {
            $digits = '966'.substr($digits, 1);
        }

        // If provided without '+', accept country prefixed forms.
        // Egypt: 20 + 10 digits (total 12)
        if (preg_match('/^20\d{10}$/', $digits) === 1) {
            return $digits;
        }

        // Saudi: 966 + 9 digits (total 12) — typically starts with 9665...
        if (preg_match('/^966\d{9}$/', $digits) === 1) {
            return $digits;
        }

        // Generic international E.164 (matches driver API validation: 10–15 digits).
        if (preg_match('/^\d{10,15}$/', $digits) === 1 && strlen($digits) <= 14) {
            return $digits;
        }

        return null;
    }

    public static function normalizeEgyptPhone(?string $value): ?string
    {
        $normalized = self::normalizePhone($value);
        if ($normalized === null) {
            return null;
        }

        return preg_match('/^20\d{10}$/', $normalized) === 1 ? $normalized : null;
    }

    public static function isValidEgyptPhone(?string $value): bool
    {
        return self::normalizeEgyptPhone($value) !== null;
    }
}
