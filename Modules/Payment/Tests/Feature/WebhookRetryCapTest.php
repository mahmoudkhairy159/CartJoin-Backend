<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Jobs\ProcessPaymentWebhookJob;
use Modules\Payment\App\Jobs\RetryFailedPaymentWebhooksJob;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentEvent;
use Modules\Payment\App\Models\PaymentReconciliationCase;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * BE-1: the webhook sweeper's re-dispatch loop is bounded. It used to
 * re-dispatch every recorded-but-unprocessed event older than ten minutes,
 * every five minutes, forever — a deterministic failure produced three
 * failed jobs every five minutes indefinitely (audit M3). Now attempts are
 * counted on payment_events.retry_attempts, retries back off exponentially
 * from payment_events.last_retry_at, and at the cap
 * (payment.webhook_retry_max_attempts, default 10) the event is
 * dead-lettered into a payment_event_review reconciliation case.
 */
final class WebhookRetryCapTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected int $tenantId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->tenantId = (int) $this->tenant->id;

        // The sweeper resolves the payment through the service; every test
        // here pins a fixed payment so normalization output does not matter.
        $this->partialMock(PaymentServiceInterface::class, function ($mock): void {
            $mock->shouldReceive('resolvePaymentFromNormalizedWebhook')
                ->andReturnUsing(fn () => $this->payment());
        });
    }

    public function test_sweeper_re_dispatches_an_aged_event_and_counts_the_attempt(): void
    {
        Queue::fake([ProcessPaymentWebhookJob::class]);
        $event = $this->unprocessedEvent();

        (new RetryFailedPaymentWebhooksJob($this->tenantId))->handle(app(PaymentServiceInterface::class));

        Queue::assertPushed(ProcessPaymentWebhookJob::class, 1);
        $event = $event->refresh();
        self::assertSame(1, (int) $event->retry_attempts);
        self::assertNotNull($event->last_retry_at);
        self::assertSame(0, PaymentReconciliationCase::query()->count());
    }

    public function test_sweeper_respects_the_backoff_window_of_the_last_attempt(): void
    {
        Queue::fake([ProcessPaymentWebhookJob::class]);
        $event = $this->unprocessedEvent(['retry_attempts' => 1, 'last_retry_at' => now()]);

        (new RetryFailedPaymentWebhooksJob($this->tenantId))->handle(app(PaymentServiceInterface::class));

        // Attempt 1 backs off for 10 minutes — a sweep five minutes later
        // must skip the event instead of hammering it.
        Queue::assertNotPushed(ProcessPaymentWebhookJob::class);
        self::assertSame(1, (int) $event->refresh()->retry_attempts);
    }

    public function test_sweeper_re_dispatches_after_the_backoff_window_elapses(): void
    {
        Queue::fake([ProcessPaymentWebhookJob::class]);
        $event = $this->unprocessedEvent(['retry_attempts' => 1, 'last_retry_at' => now()->subMinutes(11)]);

        (new RetryFailedPaymentWebhooksJob($this->tenantId))->handle(app(PaymentServiceInterface::class));

        Queue::assertPushed(ProcessPaymentWebhookJob::class, 1);
        self::assertSame(2, (int) $event->refresh()->retry_attempts);
    }

    public function test_sweeper_stops_at_the_cap_and_opens_a_dead_letter_case(): void
    {
        Queue::fake([ProcessPaymentWebhookJob::class]);
        $event = $this->unprocessedEvent([
            'retry_attempts' => 10,
            'last_retry_at' => now()->subHours(12),
        ]);

        (new RetryFailedPaymentWebhooksJob($this->tenantId))->handle(app(PaymentServiceInterface::class));

        Queue::assertNotPushed(ProcessPaymentWebhookJob::class);
        self::assertSame(10, (int) $event->refresh()->retry_attempts);

        $case = PaymentReconciliationCase::query()->sole();
        self::assertSame('payment_event_review', $case->kind);
        self::assertSame('event:'.$event->id, $case->subject_key);
        self::assertSame('webhook_retry_cap_reached', $case->reason);
        self::assertSame('needs_review', $case->state);
        self::assertSame($event->id, (int) $case->payment_event_id);
    }

    public function test_the_cap_comes_from_config(): void
    {
        Queue::fake([ProcessPaymentWebhookJob::class]);
        config(['payment.webhook_retry_max_attempts' => 2]);
        $event = $this->unprocessedEvent([
            'retry_attempts' => 2,
            'last_retry_at' => now()->subHours(12),
        ]);

        (new RetryFailedPaymentWebhooksJob($this->tenantId))->handle(app(PaymentServiceInterface::class));

        Queue::assertNotPushed(ProcessPaymentWebhookJob::class);
        self::assertSame(1, PaymentReconciliationCase::query()->count());
    }

    private function payment(): Payment
    {
        return Payment::factory()->paymob()->create([
            'tenant_id' => $this->tenantId,
            'amount' => '100.00',
            'currency_id' => 1,
            'status' => PaymentStatus::PENDING,
            'provider_transaction_id' => 'txn-sweep-'.uniqid(),
        ]);
    }

    private function unprocessedEvent(array $overrides = []): PaymentEvent
    {
        return PaymentEvent::create([
            'tenant_id' => $this->tenantId,
            'provider' => 'paymob',
            'event_type' => 'payment.succeeded',
            'provider_event_id' => 'sweep-'.uniqid(),
            'payload' => [],
            'processed' => false,
            'idempotency_key' => $this->tenantId.':paymob:sweep-'.uniqid(),
            'created_at' => now()->subMinutes(11),
            ...$overrides,
        ]);
    }
}
