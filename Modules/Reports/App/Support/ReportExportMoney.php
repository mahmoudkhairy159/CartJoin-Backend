<?php

declare(strict_types=1);

namespace Modules\Reports\App\Support;

use Modules\BaseModule\App\Support\ExportMoney;

/** Formats monetary leaves in downloadable report JSON only. */
final class ReportExportMoney
{
    public static function format(array $document): array
    {
        array_walk_recursive($document, static function (mixed &$value, string|int $key): void {
            if (! is_string($key) || ! is_string($value)
                || ! preg_match('/^-?\d+\.\d{2}$/D', $value)
                || preg_match('/(?:rate|ratio|percent|percentage|multiplier|score|weight|quantity|count)$/', $key)
                || ! preg_match('/(?:amount|balance|total|revenue|sales|profit|cost|price|discount|refund|liability|funding|spend|fee|paid|tax|gross|net)/', $key)) {
                return;
            }

            $value = ExportMoney::format($value);
        });

        return $document;
    }
}
