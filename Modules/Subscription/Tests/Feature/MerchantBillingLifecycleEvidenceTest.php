<?php

declare(strict_types=1);

namespace Modules\Subscription\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Subscription\App\Contracts\MerchantBillingLifecycleReadInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Enums\MerchantBillingLifecycleEventKind as Kind;
use Modules\Subscription\App\Models\MerchantBillingLifecycleEvent;
use Modules\Subscription\App\Models\SubscriptionPlan;
use Modules\Tenant\App\Models\Tenant;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class MerchantBillingLifecycleEvidenceTest extends TestCase
{
    use RefreshDatabase { beginDatabaseTransaction as private beginOriginalDatabaseTransaction; }

    public function beginDatabaseTransaction(): void
    {
        $pdo = DB::connection()->getPdo();
        $pdo->exec('PRAGMA foreign_keys = ON');
        $this->beginOriginalDatabaseTransaction();
        $this->beforeApplicationDestroyed(fn () => $pdo->exec('PRAGMA foreign_keys = OFF'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-20T09:00:00.900000Z'));
        config(['subscription.test_adapter_enabled' => true]);
        Queue::fake();
    }

    private function billing(): SubscriptionServiceInterface
    {
        return app(SubscriptionServiceInterface::class);
    }

    private function reader(): MerchantBillingLifecycleReadInterface
    {
        return app(MerchantBillingLifecycleReadInterface::class);
    }

    private function plan(array $overrides = []): SubscriptionPlan
    {
        return $this->billing()->createPlan(array_replace(['slug' => 'billing-lifecycle-'.Str::lower(Str::random(8)), 'version' => 1, 'billing_cycle' => 1,
            'currency_code' => 'EGP', 'price' => '100.00', 'trial_days' => 0, 'grace_days' => 7, 'max_products' => 100,
            'max_vendors' => 10, 'max_staff' => 10, 'marketplace_enabled' => 1, 'is_published' => 1, 'is_active' => 1, 'is_test' => 1,
            'en' => ['name' => 'Synthetic package'], 'ar' => ['name' => 'باقة تجريبية']], $overrides));
    }

    private function invoice(Tenant $tenant, SubscriptionPlan $plan): int
    {
        $this->billing()->enroll($tenant->id, $plan->id);
        $quote = $this->billing()->quote($tenant->id, $plan->id);

        return $this->billing()->requestChange($tenant->id, $quote['quote_id'], (string) Str::uuid())['invoice_id'];
    }

    private function episodes(?int $tenant = null, ?string $cutoff = null): array
    {
        return $this->reader()->episodesBatch($tenant, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2027-03-01'),
            CarbonImmutable::parse($cutoff ?? '2027-02-01'), 0, 200)->items;
    }

    public function test_actual_activation_and_idempotent_payment_retain_terms_and_canonical_test_provenance(): void
    {
        $tenant = Tenant::factory()->create();
        $plan = $this->plan();
        $invoice = $this->invoice($tenant, $plan);
        $event = (string) Str::uuid();
        $this->billing()->testPayment($tenant->id, $invoice, $event, true);
        $this->billing()->testPayment($tenant->id, $invoice, $event, true);
        self::assertSame(2, DB::table('merchant_billing_lifecycle_terms')->count());
        self::assertSame(1, DB::table('merchant_billing_lifecycle_events')->where('kind', Kind::CAPTURE_OBSERVED->value)->count());
        self::assertSame(1, count($this->episodes($tenant->id)));
        self::assertTrue($this->episodes($tenant->id)[0]['is_test']);
        self::assertSame('renewal_gap', $this->episodes($tenant->id)[0]['kind']);
        self::assertSame('2026-12-20T09:00:00.000000+00:00', $this->episodes($tenant->id)[0]['occurred_at']);
    }

    public function test_commercial_no_charge_application_is_not_capture_and_opens_no_paid_renewal_failure(): void
    {
        $tenant = Tenant::factory()->create();
        $invoice = $this->invoice($tenant, $this->plan(['price' => '0.00', 'is_test' => 0]));
        self::assertSame([], $this->episodes($tenant->id));
        self::assertSame(0, DB::table('merchant_billing_lifecycle_events')->where('kind', Kind::CAPTURE_OBSERVED->value)->count());
        self::assertSame(1, DB::table('merchant_billing_lifecycle_events')->where('kind', Kind::RESOLVED_NO_CHARGE->value)->count());
        self::assertSame(0, DB::table('merchant_billing_lifecycle_terms')->where('invoice_id', $invoice)->value('positive_capture_proven'));
        self::assertSame(0, DB::table('merchant_billing_lifecycle_terms')->where('invoice_id', $invoice)->value('is_test'));
    }

    public function test_failure_attempts_share_one_episode_and_unbounded_lifetime_history_is_paged(): void
    {
        $tenant = Tenant::factory()->create();
        $invoice = $this->invoice($tenant, $this->plan());
        for ($attempt = 0; $attempt < 205; $attempt++) {
            $this->billing()->testPayment($tenant->id, $invoice, 'declined-'.$attempt, false);
        }
        $episodes = $this->episodes($tenant->id, '2026-11-21');
        self::assertCount(1, $episodes);
        self::assertSame('initial_payment_failure', $episodes[0]['kind']);
        $cursor = 0;
        $total = 0;
        do {
            $batch = $this->reader()->eventsBatch($tenant->id, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-11-21'), $cursor, 37);
            self::assertLessThanOrEqual(37, count($batch->items));
            if ($cursor > 0) {
                self::assertSame([], $batch->coverage);
            }
            $total += count($batch->items);
            $cursor = $batch->next_cursor;
        } while ($batch->has_more);
        self::assertSame(206, $total);
    }

    public function test_original_boundary_is_not_scheduler_time_and_pre_boundary_cancellation_prevents_a_gap(): void
    {
        $tenant = Tenant::factory()->create();
        $invoice = $this->invoice($tenant, $this->plan());
        $this->billing()->testPayment($tenant->id, $invoice, (string) Str::uuid(), true);
        $original = DB::table('merchant_billing_lifecycle_episodes')->first();
        $this->travelTo(CarbonImmutable::parse('2026-12-10T12:00:00Z'));
        $this->billing()->cancel($tenant->id, true);
        self::assertSame([], $this->episodes($tenant->id));
        $this->billing()->cancel($tenant->id, false);
        self::assertCount(1, $this->episodes($tenant->id));
        $this->travelTo(CarbonImmutable::parse('2027-01-22T12:00:00Z'));
        $this->billing()->processCycle($tenant->id);
        self::assertSame($original->occurred_at, $this->episodes($tenant->id)[0]['occurred_at'] === null ? null : CarbonImmutable::parse($this->episodes($tenant->id)[0]['occurred_at'])->format('Y-m-d H:i:s.u'));
        self::assertSame($original->episode_id, $this->episodes($tenant->id)[0]['episode_id']);
    }

    public function test_microsecond_knowledge_boundary_is_exclusive_and_original_rows_are_immutable(): void
    {
        $tenant = Tenant::factory()->create();
        $invoice = $this->invoice($tenant, $this->plan());
        $this->billing()->testPayment($tenant->id, $invoice, 'one-decline', false);
        self::assertSame([], $this->episodes($tenant->id, '2026-11-20T09:00:00.900000Z'));
        self::assertCount(1, $this->episodes($tenant->id, '2026-11-20T09:00:00.900001Z'));
        $row = MerchantBillingLifecycleEvent::query()->firstOrFail();
        $this->expectException(\LogicException::class);
        $row->update(['is_test' => 0]);
    }

    public function test_current_tenant_scope_cannot_read_another_billing_lifecycle(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $this->expectException(HttpException::class);
        $this->episodes($other->id);
    }

    public function test_same_period_upgrade_keeps_one_original_boundary_and_blocked_paid_invoice_reconciles_without_duplicate_term(): void
    {
        $tenant = Tenant::factory()->create();
        $initial = $this->plan();
        $invoice = $this->invoice($tenant, $initial);
        $this->billing()->testPayment($tenant->id, $invoice, 'activate', true);
        $boundary = DB::table('merchant_billing_lifecycle_episodes')->where('kind', 1)->first();
        $this->travel(1)->days();
        $higher = $this->plan(['price' => '200.00']);
        $quote = $this->billing()->quote($tenant->id, $higher->id);
        $change = $this->billing()->requestChange($tenant->id, $quote['quote_id'], (string) Str::uuid());
        $this->billing()->cancel($tenant->id, true);
        $paid = $this->billing()->testPayment($tenant->id, $change['invoice_id'], 'captured-before-apply', true);
        self::assertSame('paid_unprovisioned', $this->billing()->overview($tenant->id)['subscription']->exception_code);
        self::assertSame(1, DB::table('merchant_billing_lifecycle_episodes')->where('kind', 3)->count());
        self::assertSame(2, DB::table('merchant_billing_lifecycle_terms')->count());
        $capture = DB::table('merchant_billing_lifecycle_events')->where('invoice_id', $paid->id)->where('kind', Kind::CAPTURE_OBSERVED->value)->first();
        self::assertNotNull($capture);
        $this->billing()->cancel($tenant->id, false);
        $this->billing()->reconcilePaidInvoice($tenant->id, $paid->id);
        $this->billing()->reconcilePaidInvoice($tenant->id, $paid->id);
        self::assertSame(3, DB::table('merchant_billing_lifecycle_terms')->count());
        self::assertSame(1, DB::table('merchant_billing_lifecycle_episodes')->where('kind', 1)->count());
        self::assertSame($boundary->occurred_at, DB::table('merchant_billing_lifecycle_episodes')->where('kind', 1)->value('occurred_at'));
        self::assertSame($boundary->snapshot, DB::table('merchant_billing_lifecycle_episodes')->where('kind', 1)->value('snapshot'));
        self::assertSame($boundary->id, DB::table('merchant_billing_lifecycle_invoice_links')->where('invoice_id', $paid->id)->value('episode_id'));
    }

    public function test_timely_renewal_is_continuity_not_a_gap_or_recovery_event(): void
    {
        $tenant = Tenant::factory()->create();
        $invoice = $this->invoice($tenant, $this->plan());
        $this->billing()->testPayment($tenant->id, $invoice, 'first-paid', true);
        $end = CarbonImmutable::parse(DB::table('merchant_billing_lifecycle_episodes')->value('occurred_at'), 'UTC');
        $this->travelTo($end);
        $this->billing()->processCycle($tenant->id);
        $renewal = $this->billing()->invoices($tenant->id)->firstWhere('id', '!=', $invoice);
        $this->billing()->testPayment($tenant->id, $renewal->id, 'timely-renewal', true);
        $asOf = $end->addDay();
        $episodes = $this->reader()->episodesBatch($tenant->id, $end->startOfMonth(), $end->addMonth()->startOfMonth(), $asOf)->items;
        self::assertSame([], $episodes);
        $events = $this->reader()->eventsBatch($tenant->id, $end->startOfMonth(), $end->addMonth()->startOfMonth(), $asOf)->items;
        self::assertNotContains('payment_recovered', array_column($events, 'kind'));
        self::assertNotContains('opened', array_column($events, 'kind'));
        self::assertContains('term_applied', array_column($events, 'kind'));
    }

    public function test_actual_trial_only_tenant_deletion_marks_source_unavailable_without_private_payloads(): void
    {
        $tenant = Tenant::factory()->create();
        $this->billing()->enroll($tenant->id, $this->plan(['is_test' => 0, 'trial_days' => 14])->id);
        DB::transaction(fn () => $tenant->delete());
        app(TenantContextInterface::class)->end();
        self::assertSame(0, DB::table('merchant_billing_lifecycle_terms')->count());
        $marker = DB::table('merchant_billing_lifecycle_unavailable')->first();
        self::assertNotNull($marker);
        self::assertSame(['tenant_scope_id', 'is_test', 'source_recorded_at', 'deletion_observed_at'], array_keys((array) $marker));
        $batch = $this->reader()->episodesBatch(null, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-11-21'));
        self::assertFalse($batch->coverage['complete']);
        self::assertTrue($batch->coverage['legacy_scope_unresolved']);
        self::assertSame(1, $batch->coverage['unknown_baseline']);
    }

    public function test_failed_restricted_delete_and_rolled_back_delete_never_leave_unavailable_markers(): void
    {
        $tenant = Tenant::factory()->create();
        $invoice = $this->invoice($tenant, $this->plan());
        $this->billing()->testPayment($tenant->id, $invoice, 'paid-restrict', true);
        // Independent dependency exercises a real failed SQL DELETE; tenant-wide cascades alone are not a restriction.
        Schema::create('billing_lifecycle_delete_blockers', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
        });
        DB::table('billing_lifecycle_delete_blockers')->insert(['tenant_id' => $tenant->id]);
        try {
            DB::transaction(fn () => $tenant->delete());
            self::fail('An independent foreign-key restriction must remain enforced.');
        } catch (QueryException) {
            self::assertSame(0, DB::table('merchant_billing_lifecycle_unavailable')->count());
            self::assertTrue(DB::table('tenants')->where('id', $tenant->id)->exists());
        }
        $trial = Tenant::factory()->create();
        $this->billing()->enroll($trial->id, $this->plan(['is_test' => 0, 'trial_days' => 14])->id);
        try {
            DB::transaction(function () use ($trial): void {
                $trial->delete();
                throw new \RuntimeException('controlled rollback');
            });
        } catch (\RuntimeException $e) {
            self::assertSame('controlled rollback', $e->getMessage());
        }
        self::assertSame(0, DB::table('merchant_billing_lifecycle_unavailable')->count());
        self::assertTrue(DB::table('tenants')->where('id', $trial->id)->exists());
    }

    public function test_actual_deleted_open_episode_keeps_anonymous_baseline_but_future_term_anchor_never_becomes_failure(): void
    {
        $tenant = Tenant::factory()->create();
        $invoice = $this->invoice($tenant, $this->plan());
        $this->billing()->testPayment($tenant->id, $invoice, 'first-failure', false);
        $opened = $this->episodes($tenant->id, '2026-11-21')[0];
        $this->billing()->testPayment($tenant->id, $invoice, 'subsequent-capture', true);
        self::assertSame(2, DB::table('merchant_billing_lifecycle_episodes')->count());
        DB::transaction(fn () => $tenant->delete());
        app(TenantContextInterface::class)->end();
        $after = $this->episodes(null, '2027-02-01');
        self::assertCount(1, $after);
        self::assertSame($opened['episode_id'], $after[0]['episode_id']);
        self::assertSame($opened['occurred_at'], $after[0]['occurred_at']);
        self::assertSame($opened['recorded_at'], $after[0]['recorded_at']);
        self::assertTrue($after[0]['scope_unavailable']);
        self::assertTrue($after[0]['is_test']);
        self::assertFalse($after[0]['coverage']['complete']);
        self::assertFalse($after[0]['payment_recovery']['observed']);
        $columns = array_keys((array) DB::table('merchant_billing_lifecycle_deleted_episodes')->first());
        self::assertSame(['id', 'tenant_scope_id', 'episode_id', 'kind', 'is_test', 'baseline_proven', 'occurred_at', 'recorded_at', 'deletion_observed_at'], $columns);
    }

    public function test_schema_rejects_cross_tenant_invoice_attachment_to_a_source_event(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $firstInvoice = $this->invoice($tenant, $this->plan(['price' => '0.00', 'is_test' => 0]));
        $otherInvoice = $this->invoice($other, $this->plan(['price' => '0.00', 'is_test' => 0]));
        $original = (array) DB::table('merchant_billing_lifecycle_events')->where('invoice_id', $firstInvoice)->first();
        unset($original['id']);
        $original['invoice_id'] = $otherInvoice;
        $original['source_key'] = hash('sha256', 'cross-scope-attempt');
        $this->expectException(QueryException::class);
        DB::table('merchant_billing_lifecycle_events')->insert($original);
    }
}
