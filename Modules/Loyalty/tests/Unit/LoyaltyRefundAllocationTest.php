<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Unit;

use Modules\Loyalty\App\Services\LoyaltyRedemptionAllocationService;
use Tests\TestCase;

final class LoyaltyRefundAllocationTest extends TestCase
{
    public function test_allocation_is_exact_and_assigns_rounding_remainder_stably(): void
    {
        $service = app(LoyaltyRedemptionAllocationService::class);

        $allocations = $service->distributeAcrossItems('10.00', 101, [
            ['order_item_id' => 10, 'vendor_id' => 1, 'line_total' => '1.00', 'quantity' => 1],
            ['order_item_id' => 20, 'vendor_id' => 2, 'line_total' => '2.00', 'quantity' => 2],
        ]);

        $this->assertSame(1000, array_sum(array_column($allocations, 'value_minor')));
        $this->assertSame(101, array_sum(array_column($allocations, 'points')));
        $this->assertSame(333, $allocations[0]['value_minor']);
        $this->assertSame(667, $allocations[1]['value_minor']);
        $this->assertSame(2, $allocations[1]['original_quantity']);
    }
}
