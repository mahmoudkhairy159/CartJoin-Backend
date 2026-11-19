<?php

declare(strict_types=1);

namespace Modules\Reports\App\Support;

/** Exact count shares and nearest-rank timing samples; no interpolated or floating-point statistics. */
final class OrderOperationsMath
{
    public static function share(int $numerator, int $denominator, bool $complete = true): ?string
    {
        if ($numerator < 0 || $denominator < 0 || $numerator > $denominator) {
            throw new \DomainException('Operational counts must form a valid population.');
        }

        return ! $complete || $denominator === 0 ? null : bcdiv(bcmul((string) $numerator, '100', 2), (string) $denominator, 2);
    }

    /** @param list<int> $seconds */
    public static function latency(array $seconds): array
    {
        foreach ($seconds as $value) {
            if (! is_int($value) || $value < 0) {
                throw new \DomainException('Latency requires supported nonnegative whole seconds.');
            }
        }
        sort($seconds, SORT_NUMERIC);
        $count = count($seconds);
        $at = static fn (int $percentile): ?int => $count === 0 ? null : $seconds[intdiv($percentile * $count + 99, 100) - 1];

        return ['sample_count' => $count, 'percentile_method' => 'nearest_rank', 'p50_seconds' => $at(50), 'p90_seconds' => $at(90)];
    }
}
