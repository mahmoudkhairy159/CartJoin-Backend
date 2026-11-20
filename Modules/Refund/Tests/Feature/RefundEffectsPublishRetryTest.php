<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Commission\App\Contracts\CommissionClawbackPortInterface;
use Modules\Order\App\Models\Order;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Events\RefundSucceeded;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundReconciliationCase;
use Modules\Refund\Tests\Feature\Concerns\BuildsRefundFixtures;
use Tests\TestCase;

/**
 * BE-1: the settled-effects re-dispatch is bounded. The maintenance sweep
 * used to re-dispatch `RefundSucceeded` for every SUCCEEDED refund whose
 * effects never published, every five minutes, forever — no attempt cap,
 * no backoff, no dead letter (audit M5). Now attempts are counted on the
 * refund row, retries back off exponentially from the last attempt, and at
 * the cap the refund is dead-lettered into a refund reconciliation case.
 */
final class RefundEffectsPublishRetryTest extends TestCase
{
    use BuildsRefundFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRefundFixtures();

        // RefundClawbackHandler is final and needs commissioned items; the
        // effects loop under test only requires the port to be resolvable.
        $this->app->bind('commission.refund-clawback', fn (): CommissionClawbackPortInterface => new class implements CommissionClawbackPortInterface
        {
            public function handle(Refund $refund): void {}
        });
    }

    public function test_first_publication_dispatches_and_stamps_the_row(): void
    {
        Event::fake([RefundSucceeded::class]);

        $refund = $this->succeededRefund();

        app(RefundServiceInterface::class)->publishSettledEffects($refund);

        $refund = $refund->fresh();
        self::assertNotNull($refund->effects_published_at);
        self::assertSame(1, (int) $refund->effects_attempts);
        self::assertNotNull($refund->effects_last_attempt_at);
        Event::assertDispatched(RefundSucceeded::class, 1);
        self::assertSame(0, RefundReconciliationCase::query()->count());
    }

    public function test_publication_backs_off_from_the_last_attempt(): void
    {
        Event::fake([RefundSucceeded::class]);

        $refund = $this->succeededRefund(['effects_attempts' => 1, 'effects_last_attempt_at' => now()]);

        app(RefundServiceInterface::class)->publishSettledEffects($refund);

        Event::assertNotDispatched(RefundSucceeded::class);
        self::assertNull($refund->fresh()->effects_published_at);
        self::assertSame(1, (int) $refund->fresh()->effects_attempts);
        self::assertSame(0, RefundReconciliationCase::query()->count());
    }

    /**
     * At the cap the re-dispatch stops for good and a refund_event_review
     * case opens as the dead letter — the loop is no longer unbounded.
     */
    public function test_publication_stops_at_the_cap_and_opens_a_dead_letter_case(): void
    {
        Event::fake([RefundSucceeded::class]);

        $refund = $this->succeededRefund([
            'effects_attempts' => 10,
            'effects_last_attempt_at' => now()->subHours(12),
        ]);

        app(RefundServiceInterface::class)->publishSettledEffects($refund);

        Event::assertNotDispatched(RefundSucceeded::class);
        self::assertNull($refund->fresh()->effects_published_at);
        self::assertSame(10, (int) $refund->fresh()->effects_attempts);

        $case = RefundReconciliationCase::query()->sole();
        self::assertSame('refund_event_review', $case->kind);
        self::assertSame('refund:effects:'.$refund->id, $case->subject_key);
        self::assertSame('refund_effects_dead_letter', $case->reason);
        self::assertSame('needs_review', $case->state);

        // Re-running the sweep is a no-op: the case already exists and the
        // refund never re-dispatches.
        app(RefundServiceInterface::class)->publishSettledEffects($refund);
        Event::assertNotDispatched(RefundSucceeded::class);
        self::assertSame(1, RefundReconciliationCase::query()->count());
    }

    private function succeededRefund(array $overrides = []): Refund
    {
        $order = Order::factory()->create([
            'tenant_id' => $this->tenantId,
            'currency_id' => 1,
            'grand_total' => '50.00',
        ]);

        return Refund::factory()->create([
            'tenant_id' => $this->tenantId,
            'order_id' => $order->id,
            'currency_id' => 1,
            'status' => RefundStatus::SUCCEEDED,
            'amount' => '50.00',
            'settled_at' => now(),
            'effects_requested_at' => now(),
            'effects_published_at' => null,
            ...$overrides,
        ]);
    }
}
