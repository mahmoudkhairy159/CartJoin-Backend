<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\PaymentGatewayInterface;
use Modules\Payment\App\Jobs\RunReconciliationCheck;
use Modules\Payment\App\Jobs\SweepReconciliationChecks;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Payment\App\Models\PaymentIntent;
use Modules\Payment\App\Reconciliation\CaseCheckResult;
use Modules\Payment\App\Reconciliation\CaseLedger;
use Modules\Payment\App\Reconciliation\ProviderBinding;
use Modules\Payment\App\Reconciliation\ProviderReconciliationEvidenceInterface;
use Modules\Payment\App\Reconciliation\ReconciliationCase;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class ReconciliationDeskTest extends TestCase
{
    use RefreshDatabase;

    private const PAYMENT = '/api/tenant/v1/payment-reconciliation';

    private const REFUND = '/api/tenant/v1/refund-reconciliation';

    protected function setUp(): void
    {
        parent::setUp();
        config(['tenancy.enabled' => true]);
        Http::preventStrayRequests();
    }

    public function test_read_and_commands_require_distinct_grants_and_resolved_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $case = $this->paymentCase($tenant);
        $url = self::PAYMENT.'/'.$case->public_id;
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($this->staff($tenant, []), 'tenant-api')->getJson($url)->assertForbidden();
        $viewer = $this->staff($tenant, ['payment-reconciliation.show']);
        $this->actingAs($viewer, 'tenant-api')->getJson($url)
            ->assertOk()->assertJsonPath('data.id', $case->public_id)->assertJsonPath('data.actions', []);
        $this->postJson($url.'/assign', $this->command())->assertForbidden();
        $this->getJson(self::PAYMENT.'?tenant_id='.$other->id)->assertUnprocessable()->assertJsonValidationErrors('tenant_id');
        $this->actingAs($this->staff($other, ['payment-reconciliation.show', 'payment-reconciliation.review']), 'tenant-api')
            ->getJson($url)->assertNotFound();
        $this->postJson($url.'/assign', $this->command())->assertNotFound();
    }

    public function test_commands_are_idempotent_and_evidence_is_private_and_tenant_bound(): void
    {
        Queue::fake();
        $tenant = Tenant::factory()->create();
        $foreign = Tenant::factory()->create();
        $case = $this->paymentCase($tenant);
        $staff = $this->staff($tenant, ['payment-reconciliation.show', 'payment-reconciliation.review']);
        $this->actingAs($staff, 'tenant-api');
        $url = self::PAYMENT.'/'.$case->public_id;
        $this->postJson($url.'/submit-evidence', $this->command())->assertUnprocessable()->assertJsonValidationErrors('reference');
        $foreignEvent = DB::table('payment_events')->insertGetId([
            'tenant_id' => $foreign->id, 'provider' => 'paymob', 'event_type' => 'payment.succeeded',
            'provider_event_id' => 'synthetic', 'payload' => '{}', 'processed' => 1, 'idempotency_key' => 'synthetic-foreign',
            'created_at' => now(),
        ]);
        $this->postJson($url.'/submit-evidence', $this->command() + ['event_id' => $foreignEvent])->assertNotFound();

        $assign = $this->command();
        $this->postJson($url.'/assign', $assign)->assertOk()
            ->assertJsonPath('data.owner_id', $staff->id)->assertJsonPath('data.revision', 2);
        $this->postJson($url.'/assign', $assign)->assertOk()->assertJsonPath('data.revision', 2);
        $this->postJson($url.'/request-check', $assign)->assertConflict();
        $this->postJson($url.'/request-check', $this->command())->assertConflict();

        $evidence = $this->command(2) + ['reference' => 'private-provider-reference'];
        $this->postJson($url.'/submit-evidence', $evidence)->assertAccepted()->assertJsonPath('data.state', 'checking');
        $this->postJson($url.'/submit-evidence', $evidence)->assertAccepted()->assertJsonPath('data.revision', 3);
        Queue::assertPushed(RunReconciliationCheck::class, 1);
        $this->getJson($url)->assertOk()->assertJsonCount(3, 'data.events')->assertDontSee('private-provider-reference');
        $this->assertDatabaseCount('payment_reconciliation_case_events', 3);
    }

    public function test_oversight_is_read_only_and_operations_requires_the_specific_finance_grant(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $case = $this->paymentCase($tenant);
        $this->paymentCase($other);
        $role = Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL]);
        $admin = Admin::factory()->create(['role_id' => $role->id]);
        $this->actingAs($admin, 'admin-api')
            ->getJson('/api/admin/v1/payment-reconciliation?tenant_id='.$tenant->id)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.actions', []);
        $this->getJson('/api/admin/v1/payment-reconciliation/'.$case->public_id.'?tenant_id='.$other->id)->assertNotFound();
        $this->postJson('/api/admin/v1/payment-reconciliation/'.$case->public_id.'/assign', $this->command())->assertNotFound();

        $operations = '/api/tenant/v1/marketplace-operations/queues/payment-reconciliation';
        $this->actingAs($this->staff($tenant, ['marketplace-operations.show']), 'tenant-api')->getJson($operations)->assertForbidden();
        $this->actingAs($this->staff($tenant, ['marketplace-operations.show', 'payment-reconciliation.show']), 'tenant-api')
            ->getJson($operations)->assertOk()->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.case_id', $case->public_id)->assertJsonPath('data.items.0.kind', 'hosted_attempt_unknown')
            ->assertJsonMissingPath('data.items.0.subject_key');
    }

    public function test_refund_replacement_requires_separate_permission_and_definitive_evidence_state(): void
    {
        Queue::fake();
        $tenant = Tenant::factory()->create();
        $ledger = app(CaseLedger::class);
        $ambiguous = $ledger->open('refund', $tenant->id, 'refund_dispatch_unknown', 'refund:10', ['refund_id' => 10], 'refund_outcome_unknown');
        $rejected = $ledger->open('refund', $tenant->id, 'refund_source_attention', 'refund:11', ['refund_id' => 11], 'refund_rejected_final');
        $reader = $this->staff($tenant, ['refund-reconciliation.show', 'refund-reconciliation.review']);
        $this->actingAs($reader, 'tenant-api')->postJson(self::REFUND.'/'.$rejected->public_id.'/replace-failed-leg', $this->command())
            ->assertForbidden();
        $operator = $this->staff($tenant, ['refund-reconciliation.show', 'refund-reconciliation.retry']);
        $this->actingAs($operator, 'tenant-api')->postJson(self::REFUND.'/'.$ambiguous->public_id.'/replace-failed-leg', $this->command())
            ->assertConflict();
        $this->postJson(self::REFUND.'/'.$rejected->public_id.'/replace-failed-leg', $this->command())->assertAccepted();
        Queue::assertPushed(RunReconciliationCheck::class, 1);
        Http::assertNothingSent();
    }

    public function test_evidence_application_receipt_replays_without_running_the_transition_twice(): void
    {
        $tenant = Tenant::factory()->create();
        $ledger = app(CaseLedger::class);
        $case = $this->paymentCase($tenant);
        $runs = 0;
        $transition = function () use (&$runs): CaseCheckResult {
            $runs++;

            return new CaseCheckResult('resolved', 'verified_capture');
        };

        self::assertSame('resolved', $ledger->applyEvidence($case, 'signed-event:1', $transition)->state);
        self::assertSame('resolved', $case->fresh()->state);
        self::assertSame('verified_capture', $ledger->applyEvidence($case, 'signed-event:1', $transition)->reason);
        self::assertSame(1, $runs);
        $ledger->finish($case, new CaseCheckResult('resolved', 'verified_capture'));
        self::assertSame('resolved', $case->fresh()->state);
        $this->assertDatabaseCount('payment_reconciliation_case_events', 3);
    }

    public function test_evidence_for_an_older_case_revision_does_not_run_its_transition(): void
    {
        $tenant = Tenant::factory()->create();
        $case = $this->paymentCase($tenant);
        $case->fresh()->update(['revision' => 2]);

        $result = app(CaseLedger::class)->applyEvidence($case, 'signed-event:2', function (): CaseCheckResult {
            self::fail('A superseded case must not apply financial evidence.');
        });

        self::assertSame('check_superseded', $result->reason);
        $this->assertDatabaseCount('payment_reconciliation_case_events', 1);
    }

    public function test_lost_command_dispatch_is_recovered_after_its_lease_expires(): void
    {
        Queue::fake();
        $tenant = Tenant::factory()->create();
        $case = $this->paymentCase($tenant);
        $case->update(['state' => 'checking', 'due_at' => now(), 'lease_until' => now()->addMinute()]);
        $job = new SweepReconciliationChecks($tenant->id, 'payment');
        app()->call([$job, 'handle']);
        Queue::assertNothingPushed();
        $this->travel(2)->minutes();
        app()->call([$job, 'handle']);
        Queue::assertPushed(RunReconciliationCheck::class, fn ($job) => $job->caseId === $case->id && $job->tenantId === $tenant->id);
    }

    public function test_a_queue_error_preserves_the_command_receipt_and_leaves_the_case_due(): void
    {
        $tenant = Tenant::factory()->create();
        $case = $this->paymentCase($tenant);
        $staff = $this->staff($tenant, ['payment-reconciliation.show', 'payment-reconciliation.review']);
        Bus::shouldReceive('dispatch')->once()->withArgs(
            fn (RunReconciliationCheck $job) => $job->caseId === $case->id && $job->tenantId === $tenant->id,
        )->andThrow(new \RuntimeException('queue unavailable'));

        $url = self::PAYMENT.'/'.$case->public_id.'/request-check';
        $command = $this->command();
        $this->actingAs($staff, 'tenant-api')->postJson($url, $command)->assertAccepted();
        $this->postJson($url, $command)->assertAccepted()->assertJsonPath('data.revision', 2);
        $case->refresh();
        self::assertSame('checking', $case->state);
        self::assertTrue($case->due_at->lte(now()));
        self::assertNull($case->lease_until);
        $this->assertDatabaseCount('payment_reconciliation_case_events', 2);
    }

    public function test_an_unsupported_provider_check_keeps_the_case_open_without_network(): void
    {
        Queue::fake();
        $tenant = Tenant::factory()->create();
        $case = $this->paymentCase($tenant);
        $staff = $this->staff($tenant, ['payment-reconciliation.show', 'payment-reconciliation.review']);
        $url = self::PAYMENT.'/'.$case->public_id;
        $this->actingAs($staff, 'tenant-api')->postJson($url.'/request-check', $this->command())
            ->assertAccepted()->assertJsonPath('data.state', 'checking');

        $job = new RunReconciliationCheck($tenant->id, 'payment', $case->id);
        app()->call([$job, 'handle']);
        app()->call([$job, 'handle']);

        $this->getJson($url)->assertOk()->assertJsonPath('data.state', 'needs_review')
            ->assertJsonPath('data.reason', 'authoritative_provider_evidence_unavailable')
            ->assertJsonCount(3, 'data.events');
        Http::assertNothingSent();
    }

    public function test_provider_inquiry_does_not_follow_a_payment_to_a_foreign_intent(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $gateway = PaymentGateway::factory()->paymob()->create(['tenant_id' => $tenant->id]);
        $order = Order::factory()->create(['tenant_id' => $tenant->id]);
        $intent = PaymentIntent::create([
            'tenant_id' => $other->id, 'currency_id' => $order->currency_id, 'amount' => '12.00',
            'provider' => 'paymob', 'provider_intent_id' => 'foreign-reference', 'status' => 'processing',
            'metadata' => ['provider_binding_fingerprint' => ProviderBinding::fingerprint($gateway)],
        ]);
        $payment = Payment::factory()->paymob()->create(['tenant_id' => $tenant->id, 'order_id' => $order->id,
            'payment_intent_id' => $intent->id, 'currency_id' => $order->currency_id]);
        $case = app(CaseLedger::class)->open('payment', $tenant->id, 'hosted_attempt_unknown', 'payment:'.$payment->id,
            ['payment_id' => $payment->id, 'provider' => 'paymob'], 'hosted_outcome_unknown');
        $driver = $this->createMock(PaymentGatewayInterface::class);
        $driver->expects(self::never())->method('lookupTransaction');
        $this->app->instance('payment-gateway.paymob', $driver);

        self::assertNull(app(ProviderReconciliationEvidenceInterface::class)->lookup($case, null));
        Http::assertNothingSent();
    }

    public function test_payment_link_uses_an_exact_id_inside_tenant_scope(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $currency = Currency::factory()->usd()->create();
        $order = Order::factory()->create(['tenant_id' => $tenant->id, 'currency_id' => $currency->id,
            'user_id' => User::factory()->create(['tenant_id' => $tenant->id])->id]);
        $foreignOrder = Order::factory()->create(['tenant_id' => $other->id, 'currency_id' => $currency->id,
            'user_id' => User::factory()->create(['tenant_id' => $other->id])->id]);
        $payments = Payment::factory()->count(2)->create(['tenant_id' => $tenant->id, 'order_id' => $order->id, 'currency_id' => $currency->id]);
        $foreign = Payment::factory()->create(['tenant_id' => $other->id, 'order_id' => $foreignOrder->id, 'currency_id' => $currency->id]);
        $this->actingAs($this->staff($tenant, ['payments.show']), 'tenant-api');

        $this->getJson('/api/tenant/v1/payments?paymentId='.$payments[0]->id)
            ->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $payments[0]->id);
        $this->getJson('/api/tenant/v1/payments?paymentId='.$foreign->id)
            ->assertOk()->assertJsonCount(0, 'data.data');
    }

    public function test_source_links_filter_reconciliation_cases_by_exact_id_and_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $ledger = app(CaseLedger::class);
        $payment = $ledger->open('payment', $tenant->id, 'hosted_attempt_unknown', 'intent:1',
            ['payment_id' => 51], 'hosted_outcome_unknown');
        $refund = $ledger->open('refund', $tenant->id, 'refund_dispatch_unknown', 'refund:76',
            ['refund_id' => 76], 'refund_outcome_unknown');
        $ledger->open('payment', $tenant->id, 'hosted_attempt_unknown', 'intent:2', ['payment_id' => 52], 'hosted_outcome_unknown');
        $ledger->open('refund', $other->id, 'refund_dispatch_unknown', 'refund:76', ['refund_id' => 76], 'refund_outcome_unknown');
        $this->actingAs($this->staff($tenant, ['payment-reconciliation.show', 'refund-reconciliation.show']), 'tenant-api');

        $this->getJson(self::PAYMENT.'?payment_id=51')->assertOk()->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $payment->public_id);
        $this->getJson(self::REFUND.'?refund_id=76')->assertOk()->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $refund->public_id);
        $this->getJson(self::PAYMENT.'?refund_id=76')->assertUnprocessable()->assertJsonValidationErrors('refund_id');
        $this->getJson(self::REFUND.'?refund_id=0')->assertUnprocessable()->assertJsonValidationErrors('refund_id');
    }

    public function test_a_published_payment_finds_its_hosted_case_only_when_the_attempt_has_a_single_payment(): void
    {
        $tenant = Tenant::factory()->create();
        $currency = Currency::factory()->usd()->create();
        $order = Order::factory()->create(['tenant_id' => $tenant->id, 'currency_id' => $currency->id,
            'user_id' => User::factory()->create(['tenant_id' => $tenant->id])->id]);
        $intent = PaymentIntent::create([
            'tenant_id' => $tenant->id, 'order_id' => $order->id, 'currency_id' => $currency->id,
            'provider' => 'paymob', 'status' => 'processing', 'amount' => '12.34',
        ]);
        $attempt = ['tenant_id' => $tenant->id, 'order_id' => $order->id, 'currency_id' => $currency->id, 'payment_intent_id' => $intent->id];
        $payment = Payment::factory()->create($attempt);
        $case = app(CaseLedger::class)->open('payment', $tenant->id, 'hosted_attempt_unknown', 'intent:'.$intent->id,
            ['payment_intent_id' => $intent->id], 'hosted_outcome_unknown');
        $this->actingAs($this->staff($tenant, ['payment-reconciliation.show']), 'tenant-api');
        $url = self::PAYMENT.'?payment_id='.$payment->id;
        $this->getJson($url)->assertOk()->assertJsonPath('data.items.0.id', $case->public_id)
            ->assertJsonPath('data.items.0.payment_id', null)->assertJsonPath('data.items.0.matched_source_id', $payment->id);

        Payment::factory()->create($attempt);
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data.items');
    }

    private function paymentCase(Tenant $tenant): ReconciliationCase
    {
        return app(CaseLedger::class)->open('payment', $tenant->id, 'hosted_attempt_unknown', 'intent:10',
            ['payment_intent_id' => 10, 'provider' => 'paymob', 'amount' => '12.34'], 'hosted_outcome_unknown');
    }

    private function staff(Tenant $tenant, array $permissions): TenantAdmin
    {
        $role = TenantRole::create([
            'tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM, 'permissions' => $permissions,
        ]);

        return TenantAdmin::factory()->forTenant($tenant->id)->create(['role_id' => $role->id]);
    }

    private function command(int $revision = 1): array
    {
        return ['request_key' => (string) Str::uuid(), 'revision' => $revision];
    }
}
