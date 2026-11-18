<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Masks a sensitive external account reference for list/summary responses.
 *
 * Settlement references (e.g. bank account / wallet tokens) are only ever
 * shown in full on a single-record `show` response — everywhere else we
 * expose a masked form (leading asterisks + the last 4 characters) so the
 * value can still be identified without leaking it in bulk payloads.
 */
class MasksSensitiveReference
{
    /**
     * Mask the given reference, preserving only its trailing 4 characters.
     * Short or empty values collapse to a fully-masked placeholder.
     */
    public static function mask(?string $reference, int $tail = 4): string
    {
        if ($reference === null || $reference === '') {
            return '****';
        }

        if (mb_strlen($reference) <= $tail) {
            return '****';
        }

        return str_repeat('*', $tail).mb_substr($reference, -$tail);
    }
}
