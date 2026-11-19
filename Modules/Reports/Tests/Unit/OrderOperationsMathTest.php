<?php

declare(strict_types=1);

namespace Modules\Reports\Tests\Unit;

use Modules\Reports\App\Support\OrderOperationsMath;
use PHPUnit\Framework\TestCase;

final class OrderOperationsMathTest extends TestCase
{
    public function test_observed_shares_keep_open_orders_in_denominator_and_never_publish_unknown_or_empty_rates(): void
    {
        self::assertSame('25.00', OrderOperationsMath::share(1, 4));
        self::assertSame('0.00', OrderOperationsMath::share(0, 4));
        self::assertNull(OrderOperationsMath::share(0, 0));
        self::assertNull(OrderOperationsMath::share(1, 4, false));
        self::assertSame('33.33', OrderOperationsMath::share(1, 3));
        self::assertSame('100.00', OrderOperationsMath::share(3, 3));
    }

    public function test_nearest_rank_is_declared_and_preserves_real_zero_and_outlier_samples(): void
    {
        self::assertSame(['sample_count' => 0, 'percentile_method' => 'nearest_rank', 'p50_seconds' => null, 'p90_seconds' => null], OrderOperationsMath::latency([]));
        self::assertSame(['sample_count' => 1, 'percentile_method' => 'nearest_rank', 'p50_seconds' => 0, 'p90_seconds' => 0], OrderOperationsMath::latency([0]));
        self::assertSame(['sample_count' => 4, 'percentile_method' => 'nearest_rank', 'p50_seconds' => 20, 'p90_seconds' => 999], OrderOperationsMath::latency([999, 20, 0, 30]));
        self::assertSame(9, OrderOperationsMath::latency([10, 1, 2, 3, 4, 5, 6, 7, 8, 9])['p90_seconds']);
    }

    public function test_negative_timing_is_not_silently_turned_into_a_supported_sample(): void
    {
        $this->expectException(\DomainException::class);
        OrderOperationsMath::latency([10, -1]);
    }

    public function test_a_cancellation_numerator_cannot_exceed_its_population(): void
    {
        $this->expectException(\DomainException::class);
        OrderOperationsMath::share(5, 4);
    }
}
