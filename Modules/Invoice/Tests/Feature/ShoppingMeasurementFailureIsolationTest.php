<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\Tests\Feature\Concerns\BuildsMultiVendorCheckoutFixtures;
use Modules\Order\App\Models\Order;
use Modules\Storefront\App\Contracts\ShoppingFunnelRecorderInterface;
use Modules\Storefront\App\Contracts\ShoppingMeasurementRequestContextInterface;
use Modules\Storefront\App\DTOs\ShoppingJourneyContext;
use Modules\Storefront\App\Enums\ShoppingMeasurementActor;
use Modules\Vendor\App\Models\Vendor;
use RuntimeException;
use Tests\TestCase;

/** Optional measurement cannot turn a real purchase into a failed or duplicate checkout. */
final class ShoppingMeasurementFailureIsolationTest extends TestCase
{
    use BuildsMultiVendorCheckoutFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCheckoutFixtures();
        $this->bindInventoryDouble();
        request()->headers->set('X-Shopping-Journey', str_repeat('a', 64));
    }

    public function test_unavailable_measurement_context_does_not_abort_or_duplicate_a_split_purchase(): void
    {
        $this->mock(ShoppingFunnelRecorderInterface::class);
        $this->mock(ShoppingMeasurementRequestContextInterface::class)
            ->shouldReceive('forRequest')->atLeast()->once()
            ->andThrow(new RuntimeException('Optional measurement storage unavailable.'));

        $this->assertSplitPurchaseAndReplayRemainIntact('measurement-context-fault');
    }

    public function test_optional_recorder_sql_failure_does_not_poison_the_purchase_transaction(): void
    {
        $context = new ShoppingJourneyContext(
            tenantId: $this->tenantId,
            journeyId: 4242,
            actor: ShoppingMeasurementActor::AUTHENTICATED,
            principalId: $this->userId,
            ownerUserId: $this->userId,
            guestSessionId: null,
            principalHash: str_repeat('b', 64),
        );
        $this->mock(ShoppingMeasurementRequestContextInterface::class)
            ->shouldReceive('forRequest')->atLeast()->once()->andReturn($context);

        $recorder = $this->mock(ShoppingFunnelRecorderInterface::class);
        $recorder->shouldReceive('checkoutSubmitted')->once()->andReturnUsing(function (): void {
            // Exercise a real database failure, rather than a successful no-op recorder.
            DB::table('missing_optional_measurement_storage')->insert(['id' => 1]);
        });
        $recorder->shouldReceive('invoicePlaced')->zeroOrMoreTimes()->andThrow(
            new RuntimeException('Optional measurement remains unavailable.'),
        );

        $this->assertSplitPurchaseAndReplayRemainIntact('measurement-recorder-fault');
    }

    private function assertSplitPurchaseAndReplayRemainIntact(string $key): void
    {
        $transactionLevel = DB::transactionLevel();
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();
        $cart = $this->createCart();
        $this->addCartItem($cart, $this->createActiveVariant((int) $vendorA->id), 1, '10.00');
        $this->addCartItem($cart, $this->createActiveVariant((int) $vendorB->id), 1, '20.00');
        $transactionLevel = DB::transactionLevel();

        $placed = $this->runCheckout($key);
        $replayed = $this->runCheckout($key);

        $this->assertTrue($placed->created);
        $this->assertFalse($replayed->created);
        $this->assertSame($placed->invoice->id, $replayed->invoice->id);
        $this->assertSame(1, Invoice::where('tenant_id', $this->tenantId)->count());
        $this->assertSame(2, Order::where('tenant_id', $this->tenantId)->count());
        $this->assertSame(0, $cart->items()->count());
        $this->assertSame('30.00', (string) $placed->invoice->grand_total);
        $this->assertSame($transactionLevel, DB::transactionLevel());
    }
}
