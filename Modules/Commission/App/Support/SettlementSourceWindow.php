<?php

declare(strict_types=1);

namespace Modules\Commission\App\Support;

use Carbon\CarbonImmutable;

final class SettlementSourceWindow
{
    public static function normalize(string $from, string $to): array
    {
        $from = CarbonImmutable::parse($from, 'UTC')->utc();
        $to = CarbonImmutable::parse($to, 'UTC')->utc();
        if ($to->lte($from)) {
            throw new \InvalidArgumentException('Settlement source windows are half-open and positive.');
        }

        // Zero-microsecond SQL uses seconds so older second-precision rows compare at exact boundaries too.
        return [$from->format($from->micro === 0 ? 'Y-m-d H:i:s' : 'Y-m-d H:i:s.u'), $to->format($to->micro === 0 ? 'Y-m-d H:i:s' : 'Y-m-d H:i:s.u')];
    }
}
