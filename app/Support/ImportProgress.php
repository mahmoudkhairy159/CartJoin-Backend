<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Log;

final class ImportProgress
{
    /** Report counts only. Errors can include workbook values, even after password redaction. */
    public static function logChunk(string $message, int $size, array $stats, bool $dryRun): void
    {
        if ($dryRun) {
            return;
        }

        Log::info($message, [
            'chunk_size' => $size,
            'stats' => array_filter($stats, 'is_int'),
        ]);
    }
}
