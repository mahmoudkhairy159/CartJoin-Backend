<?php

declare(strict_types=1);

namespace Modules\FlashSale\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Modules\FlashSale\App\Contracts\FlashSaleServiceInterface;
use Modules\FlashSale\App\Enums\FlashSaleStatus;
use Modules\FlashSale\App\Events\FlashSaleEnded;
use Modules\FlashSale\App\Events\FlashSaleStarted;
use Modules\FlashSale\App\Jobs\ActivateScheduledFlashSalesJob;
use Modules\FlashSale\App\Jobs\DispatchDueFlashSaleTransitions;
use Modules\FlashSale\App\Jobs\EndExpiredFlashSalesJob;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleProduct;
use Modules\FlashSale\App\Models\FlashSaleTranslation;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * REQ-040-003 — Race-safe status transitions with DB::transaction +
 * lockForUpdate + post-commit event dispatch.
 *
 * SQLite in-memory: assert the mechanism (event counts, guard checks,
 * idempotent sweeps), not true concurrency.
 */
class FlashSaleTransitionRaceTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private FlashSaleServiceInterface $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'code' => 'FTRANS_T',
            'email' => 'ftrans@example.test',
            'phone' => '+8000000201',
            'is_active' => 1,
        ]);

        $this->service = app(FlashSaleServiceInterface::class);
    }

    private function createDraftSale(): FlashSale
    {
        $sale = FlashSale::create([
            'tenant_id' => $this->tenant->id,
            'status' => FlashSaleStatus::DRAFT->value,
            'starts_at' => now()->toDateTimeString(),
            'ends_at' => now()->addDay()->toDateTimeString(),
        ]);

        FlashSaleTranslation::create([
            'flash_sale_id' => $sale->id,
            'locale' => 'en',
            'name' => 'Test Sale',
            'slug' => 'test-sale-'.$sale->id,
            'description' => 'Test',
        ]);

        return $sale;
    }

    // ─── activate() ─────────────────────────────────────────────────────

    public function test_activate_transitions_draft_to_active(): void
    {
        $sale = $this->createDraftSale();
        Event::fake();

        $result = $this->service->activate($sale);

        $this->assertEquals(FlashSaleStatus::ACTIVE, $result->status);
        Event::assertDispatchedTimes(FlashSaleStarted::class, 1);
        Event::assertNotDispatched(FlashSaleEnded::class);
    }

    public function test_activate_throws_on_already_active(): void
    {
        $sale = $this->createDraftSale();
        $this->service->activate($sale);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(__('flashsale::app.flash-sales.invalid-status-transition'));

        Event::fake();
        $this->service->activate($sale->fresh());
    }

    public function test_double_activate_only_fires_event_once(): void
    {
        $sale = $this->createDraftSale();
        Event::fake();

        $this->service->activate($sale);
        Event::assertDispatchedTimes(FlashSaleStarted::class, 1);

        // Second call throws — event count stays at 1.
        try {
            $this->service->activate($sale->fresh());
        } catch (\Exception $e) {
            // Expected.
        }

        Event::assertDispatchedTimes(FlashSaleStarted::class, 1);
    }

    // ─── end() ──────────────────────────────────────────────────────────

    public function test_end_transitions_active_to_ended(): void
    {
        $sale = $this->createDraftSale();
        $this->service->activate($sale);
        Event::fake();

        $result = $this->service->end($sale->fresh());

        $this->assertEquals(FlashSaleStatus::ENDED, $result->status);
        Event::assertDispatchedTimes(FlashSaleEnded::class, 1);
    }

    public function test_end_throws_on_non_active(): void
    {
        $sale = $this->createDraftSale();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(__('flashsale::app.flash-sales.invalid-status-transition'));

        $this->service->end($sale);
    }

    // ─── cancel() ───────────────────────────────────────────────────────

    public function test_cancel_from_draft_does_not_fire_ended(): void
    {
        $sale = $this->createDraftSale();
        Event::fake();

        $result = $this->service->cancel($sale);

        $this->assertEquals(FlashSaleStatus::CANCELLED, $result->status);
        Event::assertNotDispatched(FlashSaleEnded::class);
    }

    public function test_cancel_from_active_fires_ended(): void
    {
        $sale = $this->createDraftSale();
        $this->service->activate($sale);
        Event::fake();

        $result = $this->service->cancel($sale->fresh());

        $this->assertEquals(FlashSaleStatus::CANCELLED, $result->status);
        Event::assertDispatchedTimes(FlashSaleEnded::class, 1);
    }

    public function test_cancel_throws_on_ended(): void
    {
        $sale = $this->createDraftSale();
        $this->service->activate($sale);
        $this->service->end($sale->fresh());

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(__('flashsale::app.flash-sales.invalid-status-transition'));

        $this->service->cancel($sale->fresh());
    }

    // ─── activateScheduled() — idempotent ────────────────────────────────

    public function test_activate_scheduled_skips_already_active(): void
    {
        $sale = $this->createDraftSale();
        // Manually activate first.
        $this->service->activate($sale);
        Event::fake();

        // The sweep should skip it — no duplicate event.
        $this->service->activateScheduled();

        Event::assertNotDispatched(FlashSaleStarted::class);
    }

    public function test_activate_scheduled_activates_due_draft(): void
    {
        $sale = $this->createDraftSale();
        $sale->update(['published_at' => now()->subHour()]);
        Event::fake();

        $this->service->activateScheduled();

        Event::assertDispatchedTimes(FlashSaleStarted::class, 1);
        $this->assertEquals(FlashSaleStatus::ACTIVE, $sale->fresh()->status);
    }

    public function test_elapsed_draft_needs_explicit_publication(): void
    {
        $sale = $this->createDraftSale();
        Event::fake();

        $this->service->activateScheduled();

        $this->assertSame('draft', $sale->fresh()->phase());
        Event::assertNotDispatched(FlashSaleStarted::class);
    }

    public function test_scheduler_dispatches_only_due_tenants_once_per_transition(): void
    {
        $this->createDraftSale();
        $this->createDraftSale()->update(['published_at' => now()->subDay()]);
        $this->createDraftSale()->update(['published_at' => now()->subDay()]);
        Bus::fake([ActivateScheduledFlashSalesJob::class, EndExpiredFlashSalesJob::class]);

        (new DispatchDueFlashSaleTransitions)->handle();

        Bus::assertDispatchedTimes(ActivateScheduledFlashSalesJob::class, 1);
        Bus::assertDispatched(ActivateScheduledFlashSalesJob::class, fn ($job) => $job->tenantId === $this->tenant->id);
        Bus::assertNotDispatched(EndExpiredFlashSalesJob::class);
    }

    public function test_two_campaigns_with_same_variant_cannot_publish_overlapping_windows(): void
    {
        $first = $this->createDraftSale();
        $second = $this->createDraftSale();
        $first->update(['starts_at' => now()->addHour()]);
        $second->update(['starts_at' => now()->addHours(2)]);
        foreach ([$first, $second] as $sale) {
            FlashSaleProduct::create([
                'flash_sale_id' => $sale->id, 'tenant_id' => $sale->tenant_id,
                'variant_id' => 1234, 'sale_price' => '10.00', 'is_active' => 1,
            ]);
        }

        $this->assertSame('scheduled', $this->service->activate($first)->phase());
        try {
            $this->service->activate($second);
            $this->fail('Expected overlapping published window to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('starts_at', $exception->errors());
        }
        $second->update(['starts_at' => $first->ends_at, 'ends_at' => $first->ends_at->copy()->addDay()]);

        $this->assertSame('scheduled', $this->service->activate($second)->phase());
    }

    // ─── endExpired() — idempotent ──────────────────────────────────────

    public function test_end_expired_skips_non_expired(): void
    {
        $sale = $this->createDraftSale();
        $this->service->activate($sale);
        Event::fake();

        // Sale ends tomorrow — not yet expired.
        $this->service->endExpired();

        Event::assertNotDispatched(FlashSaleEnded::class);
        $this->assertEquals(FlashSaleStatus::ACTIVE, $sale->fresh()->status);
    }

    public function test_end_expired_ends_past_due_sale(): void
    {
        $sale = $this->createDraftSale();
        $this->service->activate($sale);

        // Set ends_at to the past so the sweep picks it up.
        $sale->update(['ends_at' => now()->subMinute()]);

        Event::fake();
        $this->service->endExpired();

        Event::assertDispatchedTimes(FlashSaleEnded::class, 1);
        $this->assertEquals(FlashSaleStatus::ENDED, $sale->fresh()->status);
    }
}
