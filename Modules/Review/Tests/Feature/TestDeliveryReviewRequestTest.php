<?php

declare(strict_types=1);

namespace Modules\Review\Tests\Feature;

use Illuminate\Support\Facades\Bus;
use Modules\Order\App\Events\OrderDelivered;
use Modules\Order\App\Models\Order;
use Modules\Review\App\Jobs\SendReviewRequestJob;
use Modules\Review\App\Listeners\QueueReviewRequestListener;
use Tests\TestCase;

final class TestDeliveryReviewRequestTest extends TestCase
{
    public function test_a_test_delivery_does_not_request_a_real_customer_review(): void
    {
        Bus::fake();
        (new QueueReviewRequestListener)->handle(new OrderDelivered(new Order, true));
        Bus::assertNotDispatched(SendReviewRequestJob::class);
    }
}
