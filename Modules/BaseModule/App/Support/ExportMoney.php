<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Support;

/** Presentation formatting for monetary CSV cells; never converts to float. */
final class ExportMoney
{
    public static function format(string|int|float|null $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $raw = (string) $value;
        if (! preg_match('/^(-?)(\d+)(?:\.(\d+))?$/D', $raw, $matches)) {
            return $raw;
        }

        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $matches[2]);
        $fraction = str_pad($matches[3] ?? '', 2, '0');

        return $matches[1].$whole.'.'.$fraction;
    }
}
