<?php

declare(strict_types=1);

namespace Modules\Subscription\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Admin\App\Models\Admin;
use Modules\Payment\App\Gateways\PaymobGateway;
use Modules\Product\App\Models\Product;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Subscription\App\Contracts\LiveSubscriptionPaymentInterface;
use Modules\Subscription\App\Contracts\MerchantApplicationDocumentRepositoryInterface;
use Modules\Subscription\App\Contracts\SubscriptionBillingRepositoryInterface;
use Modules\Subscription\App\Contracts\SubscriptionFinanceRepositoryInterface;
use Modules\Subscription\App\Contracts\SubscriptionPaymentSessionRepositoryInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Enums\BillingInvoiceStatus;
use Modules\Subscription\App\Enums\HostedPaymentSessionStatus;
use Modules\Subscription\App\Enums\SubscriptionStatus;
use Modules\Subscription\App\Models\SubscriptionAuditEntry;
use Modules\Subscription\App\Models\SubscriptionInvoice;
use Modules\Subscription\App\Models\SubscriptionNotice;
use Modules\Subscription\App\Models\SubscriptionPaymentEvent;
use Modules\Subscription\App\Models\SubscriptionPaymentSession;
use Modules\Subscription\App\Models\SubscriptionProviderObservation;
use Modules\Subscription\App\Models\SubscriptionPlan;
use Modules\Subscription\App\Models\TenantSubscription;
use Modules\Subscription\App\Repositories\MerchantApplicationRepository;
use Modules\Subscription\App\Repositories\SubscriptionFinanceRepository;
use Modules\Subscription\App\Repositories\SubscriptionPaymentSessionRepository;
use Modules\Subscription\App\Repositories\SubscriptionRepository;
use Modules\Subscription\App\Services\AutomaticSubscriptionRenewal;
use Modules\Subscription\App\Services\SubscriptionCapacityPacks;
use Modules\Subscription\App\Services\SubscriptionFinanceReview;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class SubscriptionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private SubscriptionServiceInterface $billing;

    protected function setUp(): void
    {
        parent::setUp();
        config(['subscription.test_adapter_enabled' => true]);
        $this->billing = app(SubscriptionServiceInterface::class);
    }

    private function plan(array $overrides = []): SubscriptionPlan
    {
        return $this->billing->createPlan(array_replace(['slug' => 'plan-'.Str::lower(Str::random(8)), 'version' => 1, 'billing_cycle' => 1, 'currency_code' => 'EGP', 'price' => '100.00',
            'trial_days' => 14, 'grace_days' => 7, 'max_products' => 100, 'max_vendors' => 10, 'max_staff' => 10, 'marketplace_enabled' => 1, 'is_published' => 1, 'is_active' => 1, 'is_test' => 1,
            'en' => ['name' => 'Test package'], 'ar' => ['name' => 'باقة اختبار']], $overrides));
    }

    private function activate(Tenant $tenant, SubscriptionPlan $plan): SubscriptionInvoice
    {
        $this->billing->enroll((int) $tenant->id, (int) $plan->id);
        $quote = $this->billing->quote((int) $tenant->id, (int) $plan->id);
        $change = $this->billing->requestChange((int) $tenant->id, $quote['quote_id'], (string) Str::uuid());

        return $this->billing->testPayment((int) $tenant->id, $change['invoice_id'], (string) Str::uuid(), true);
    }

    public function test_subscription_repository_contracts_resolve_to_their_domain_repositories(): void
    {
        self::assertInstanceOf(MerchantApplicationRepository::class, app(MerchantApplicationDocumentRepositoryInterface::class));
        self::assertInstanceOf(SubscriptionRepository::class, app(SubscriptionBillingRepositoryInterface::class));
        self::assertInstanceOf(SubscriptionPaymentSessionRepository::class, app(SubscriptionPaymentSessionRepositoryInterface::class));
        self::assertInstanceOf(SubscriptionFinanceRepository::class, app(SubscriptionFinanceRepositoryInterface::class));
    }

    public function test_renewal_authorization_revision_is_invalidated_once_without_exposing_the_token(): void
    {
        $tenant = Tenant::factory()->create();
        $invoice = $this->activate($tenant, $this->plan());
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $payer = TenantAdmin::factory()->owner()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $sessions = app(SubscriptionPaymentSessionRepositoryInterface::class);
        $renewal = app(AutomaticSubscriptionRenewal::class);
        $sessions->authorizeMandate($tenant->id, $payer->id, $invoice->id, 'opaque-test-value');
        self::assertTrue($sessions->mandateAuthorized($tenant->id, 1));
        self::assertFalse($sessions->mandateAuthorized(Tenant::factory()->create()->id, 1));
        self::assertTrue($renewal->state($tenant->id)['enabled']);
        self::assertArrayNotHasKey('provider_token', $renewal->state($tenant->id));
        $this->travelTo($invoice->paid_at->copy()->addMonthNoOverflow());
        $this->billing->processCycle($tenant->id);
        $pending = SubscriptionInvoice::query()->where('tenant_id', $tenant->id)->where('status', BillingInvoiceStatus::PENDING->value)->sole();
        $due = collect($sessions->dueAutomaticInvoices())->sole();
        self::assertSame([$tenant->id, $pending->id], [$due->tenant_id, $due->id]);
        self::assertFalse($renewal->update($tenant->id, $payer->id, false, null)['enabled']);
        $renewal->update($tenant->id, $payer->id, false, null);
        self::assertFalse($sessions->mandateAuthorized($tenant->id, 1));
        self::assertNull($sessions->activeMandate($tenant->id));
        self::assertCount(0, collect($sessions->dueAutomaticInvoices()));
        $this->assertDatabaseHas('subscription_renewal_mandates', ['tenant_id' => $tenant->id, 'revision' => 2, 'provider_token' => null]);
        $sessions->authorizeMandate($tenant->id, $payer->id, $invoice->id, 'rotated-test-value');
        self::assertFalse($sessions->mandateAuthorized($tenant->id, 1));
        self::assertTrue($sessions->mandateAuthorized($tenant->id, 3));
    }

    public function test_capacity_versions_preserve_the_published_offer_until_a_new_version_is_published(): void
    {
        config(['subscription.capacity_packs_enabled' => true]);
        $repository = app(SubscriptionBillingRepositoryInterface::class);
        $packs = app(SubscriptionCapacityPacks::class);
        $data = ['slug' => 'extra-staff', 'version' => 1, 'resource' => 'staff', 'units' => 3,
            'billing_cycle' => 1, 'price' => '20.00', 'currency_code' => 'EGP', 'is_published' => 1];
        $original = $repository->insertCapacityVersion($data);
        $other = $repository->insertCapacityVersion(['slug' => 'other'] + $data);
        $draft = ['version' => 2, 'is_published' => 0] + $data;
        $packs->create($draft);
        self::assertSame([$original], $repository->publishedCapacityById([$original])->keys()->all());
        $replacement = $repository->insertCapacityVersion(['version' => 3] + $data);
        self::assertEqualsCanonicalizing([$replacement, $other], array_column($packs->offers(), 'id'));
        $this->expectException(ValidationException::class);
        $packs->create($draft);
    }

    public function test_refund_review_keeps_the_capture_and_requester_scoped_to_the_owning_invoice(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $invoice = $this->activate($tenant, $this->plan());
        $admin = Admin::factory()->create();
        SubscriptionPaymentSession::create(['tenant_id' => $tenant->id, 'invoice_id' => $invoice->id,
            'public_id' => (string) Str::uuid(), 'provider_order_id' => 'sample-order',
            'integration_id' => 123, 'status' => HostedPaymentSessionStatus::STARTING]);
        $capture = SubscriptionProviderObservation::create(['provider_order_id' => 'sample-order', 'provider_transaction_id' => 'capture',
            'integration_id' => 123, 'event_type' => 'payment.succeeded', 'currency_code' => 'EGP', 'amount' => '100.00',
            'retry_at' => now(), 'review_reason' => 'check_funding']);
        $refund = SubscriptionProviderObservation::create(['provider_order_id' => 'sample-order', 'provider_transaction_id' => 'reviewed-refund',
            'integration_id' => 123, 'event_type' => 'payment.refunded', 'currency_code' => 'EGP', 'amount' => '10.00',
            'retry_at' => now(), 'review_reason' => 'refund_observed']);
        $this->mock(PaymobGateway::class, function ($gateway): void {
            $gateway->shouldReceive('lookupTransaction')->once()->andReturn(['parent_transaction' => 'capture', 'integration_id' => 123]);
            $gateway->shouldReceive('handleWebhook')->once()->andReturn([
                'event_type' => 'payment.refunded', 'provider_refund_id' => 'reviewed-refund', 'amount' => '10.00', 'currency' => 'EGP',
            ]);
        });
        $finance = app(SubscriptionFinanceRepositoryInterface::class);
        self::assertNull($finance->capture($other->id, $invoice->id, 'capture'));
        self::assertNull($finance->capture($tenant->id, $invoice->id + 1, 'capture'));
        $finance->clearReviewedEvent($other->id, $invoice->id, 'reviewed-refund', 'payment.refunded');
        self::assertSame('refund_observed', $refund->fresh()->review_reason);
        $service = app(SubscriptionFinanceReview::class);
        $review = $service->requestRefundReview($tenant->id, $invoice->id, $admin->id, [
            'capture_reference' => 'capture', 'refund_reference' => 'reviewed-refund', 'amount' => '10.00', 'reason' => 'Duplicate',
            'tenant_id' => $other->id, 'requested_by' => 0,
        ]);
        self::assertNull($finance->refundReview($other->id, $review['id']));
        $this->assertDatabaseHas('subscription_refund_reviews', ['tenant_id' => $tenant->id, 'id' => $review['id'], 'requested_by' => $admin->id]);
        self::assertSame($review['id'], $service->queue()['refund_reviews']->sole()->id);
        try {
            $service->approveRefundReview($tenant->id, $review['id'], $admin->id);
            self::fail('The requester cannot approve their own refund.');
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->getStatusCode());
        }
        $reviewer = Admin::factory()->create();
        $outcome = $service->approveRefundReview($tenant->id, $review['id'], $reviewer->id);
        self::assertTrue($outcome['approved']);
        self::assertSame($outcome, $service->approveRefundReview($tenant->id, $review['id'], $reviewer->id));
        self::assertSame(0, bccomp('10.00', $finance->approvedRefundTotal($tenant->id, 'capture'), 2));
        self::assertNull($refund->fresh()->review_reason);
        self::assertSame('check_funding', $capture->fresh()->review_reason);
        self::assertCount(0, $service->queue()['refund_reviews']);
    }

    public function test_payment_return_only_reads_the_authenticated_tenants_invoice(): void
    {
        $tenant = Tenant::factory()->create();
        $invoice = $this->activate($tenant, $this->plan());
        $reference = (string) Str::uuid();
        SubscriptionPaymentSession::create([
            'tenant_id' => $tenant->id, 'invoice_id' => $invoice->id, 'public_id' => $reference,
            'integration_id' => 123, 'status' => HostedPaymentSessionStatus::STARTING,
        ]);
        $url = '/api/tenant/v1/subscription/payment-returns/'.$reference;
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $this->actingAs(TenantAdmin::factory()->owner()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]), 'tenant-api');
        $response = $this->getJson($url)->assertOk()->assertJsonPath('data.id', $invoice->id);
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $other = Tenant::factory()->create();
        $otherRole = TenantRole::create(['tenant_id' => $other->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $this->actingAs(TenantAdmin::factory()->owner()->create(['tenant_id' => $other->id, 'role_id' => $otherRole->id]), 'tenant-api');
        $this->getJson($url)->assertNotFound();
    }

    public function test_plan_versions_are_immutable_after_publication(): void
    {
        $plan = $this->plan();
        $this->expectException(\DomainException::class);
        $plan->update(['price' => '999.00']);
    }

    public function test_trial_enrollment_is_idempotent_and_uses_the_selected_version(): void
    {
        $tenant = Tenant::factory()->create();
        $plan = $this->plan();
        $first = $this->billing->enroll((int) $tenant->id, (int) $plan->id);
        $again = $this->billing->enroll((int) $tenant->id, (int) $plan->id);
        self::assertSame($first->id, $again->id);
        self::assertSame(SubscriptionStatus::TRIALING, $first->status);
        self::assertTrue(app(EntitlementServiceInterface::class)->canStartSales((int) $tenant->id));
    }

    #[TestWith([SubscriptionPaymentEvent::class])]
    #[TestWith([SubscriptionInvoice::class])]
    #[TestWith([TenantSubscription::class])]
    #[TestWith([SubscriptionAuditEntry::class])]
    public function test_refused_payment_write_can_be_replayed_once_without_partial_activation(string $model): void
    {
        $tenant = Tenant::factory()->create();
        $plan = $this->plan();
        $this->billing->enroll($tenant->id, $plan->id);
        $quote = $this->billing->quote($tenant->id, $plan->id);
        $change = $this->billing->requestChange($tenant->id, $quote['quote_id'], (string) Str::uuid());
        $event = (string) Str::uuid();
        $veto = true;
        $model::saving(static function () use (&$veto): bool {
            return ! $veto;
        });
        try {
            $this->billing->testPayment($tenant->id, $change['invoice_id'], $event, true);
            self::fail('Payment cannot activate a plan without durable evidence.');
        } catch (\RuntimeException $error) {
            self::assertSame(class_basename($model).' write was rejected.', $error->getMessage());
        }
        self::assertSame(0, SubscriptionPaymentEvent::count());
        self::assertSame(BillingInvoiceStatus::PENDING, SubscriptionInvoice::sole()->status);
        self::assertSame(SubscriptionStatus::TRIALING, TenantSubscription::sole()->status);
        $veto = false;
        $this->billing->testPayment($tenant->id, $change['invoice_id'], $event, true);
        $this->billing->testPayment($tenant->id, $change['invoice_id'], $event, true);
        self::assertSame(1, SubscriptionPaymentEvent::count());
        self::assertSame(SubscriptionStatus::ACTIVE, TenantSubscription::sole()->status);
    }

    #[TestWith(['replace'])]
    #[TestWith(['publish'])]
    #[TestWith(['retire'])]
    public function test_refused_plan_write_keeps_the_last_offer_available(string $action): void
    {
        $plan = $this->plan();
        $replacement = ['slug' => $plan->slug, 'version' => 2];
        $draft = $action === 'publish' ? $this->plan($replacement + ['is_published' => 0])->fresh() : null;
        SubscriptionPlan::saving(static fn () => false);
        try {
            match ($action) {
                'replace' => $this->plan($replacement),
                'publish' => $this->billing->publishDraft($draft->id, (int) $draft->draft_revision),
                'retire' => $this->billing->retirePlan($plan->id),
            };
            self::fail('The original offer must remain active if the requested change was rejected.');
        } catch (\RuntimeException $error) {
            self::assertSame('SubscriptionPlan write was rejected.', $error->getMessage());
        }
        self::assertSame([$plan->id], $this->billing->plans(true)->pluck('id')->all());
        self::assertNull($plan->fresh()->retired_at);
    }

    public function test_publishing_a_second_version_loads_translations_before_plan_validation(): void
    {
        $plan = $this->plan();
        $draft = $this->plan(['slug' => $plan->slug, 'version' => 2, 'is_published' => 0])->fresh();
        $published = $this->billing->publishDraft($draft->id, (int) $draft->draft_revision);
        self::assertTrue($published->is_published);
        self::assertTrue($published->relationLoaded('translations'));
        self::assertFalse($plan->fresh()->is_active);
        self::assertSame([$published->id], $this->billing->plans(true)->pluck('id')->all());
    }

    public function test_invoice_for_another_subscription_is_not_collectible(): void
    {
        $tenant = Tenant::factory()->create();
        $plan = $this->plan();
        $this->billing->enroll($tenant->id, $plan->id);
        $other = $this->billing->enroll(Tenant::factory()->create()->id, $plan->id);
        $quote = $this->billing->quote($tenant->id, $plan->id);
        $change = $this->billing->requestChange($tenant->id, $quote['quote_id'], (string) Str::uuid());
        $invoice = SubscriptionInvoice::query()->findOrFail($change['invoice_id']);
        self::assertTrue($this->billing->canCollectInvoice($tenant->id, $invoice));
        $invoice->update(['subscription_id' => $other->id]);
        self::assertFalse($this->billing->canCollectInvoice($tenant->id, $invoice->fresh()));
    }

    public function test_confirmed_quote_and_payment_replays_do_not_duplicate_activation(): void
    {
        $tenant = Tenant::factory()->create();
        $plan = $this->plan();
        $this->billing->enroll((int) $tenant->id, (int) $plan->id);
        $quote = $this->billing->quote((int) $tenant->id, (int) $plan->id);
        $key = (string) Str::uuid();
        $first = $this->billing->requestChange((int) $tenant->id, $quote['quote_id'], $key);
        self::assertSame($first, $this->billing->requestChange((int) $tenant->id, $quote['quote_id'], $key));
        $event = (string) Str::uuid();
        $paid = $this->billing->testPayment((int) $tenant->id, $first['invoice_id'], $event, true);
        $again = $this->billing->testPayment((int) $tenant->id, $first['invoice_id'], $event, true);
        self::assertSame($paid->id, $again->id);
        self::assertSame(BillingInvoiceStatus::PAID, $paid->status);
        self::assertSame(1, SubscriptionInvoice::count());
        self::assertSame(1, SubscriptionPaymentEvent::count());
        self::assertSame(SubscriptionStatus::ACTIVE, $this->billing->overview((int) $tenant->id)['subscription']->status);
    }

    public function test_trial_cuts_off_at_its_deadline_without_billing_and_paid_access_starts_on_settlement(): void
    {
        $this->travelTo(Carbon::parse('2026-01-01 10:00:00'));
        $tenant = Tenant::factory()->create();
        $tenantId = (int) $tenant->id;
        $plan = $this->plan();
        $trial = $this->billing->enroll($tenantId, (int) $plan->id);
        $deadline = $trial->trial_ends_at;

        $this->travelTo($deadline->copy()->subSecond());
        self::assertSame('trialing', $this->billing->overview($tenantId)['service_access']['state']);
        $quote = $this->billing->quote($tenantId, (int) $plan->id);
        $this->travelTo($deadline);

        self::assertSame('trial_expired', $this->billing->overview($tenantId)['service_access']['state']);
        self::assertFalse(app(EntitlementServiceInterface::class)->canStartSales($tenantId));
        $this->billing->processCycle($tenantId);
        $this->billing->processCycle($tenantId);
        self::assertSame(SubscriptionStatus::EXPIRED, $trial->fresh()->status);
        self::assertSame(0, SubscriptionInvoice::query()->where('tenant_id', $tenantId)->count());
        self::assertSame($deadline->toIso8601String(), $this->billing->enroll($tenantId, (int) $plan->id)->trial_ends_at->toIso8601String());

        $change = $this->billing->requestChange($tenantId, $quote['quote_id'], (string) Str::uuid());
        $this->travel(2)->days();
        $settledAt = now()->startOfSecond();
        $this->billing->testPayment($tenantId, $change['invoice_id'], (string) Str::uuid(), true);

        $overview = $this->billing->overview($tenantId);
        self::assertSame('active', $overview['service_access']['state']);
        self::assertTrue($settledAt->equalTo($overview['subscription']->period_starts_at));
        self::assertTrue($settledAt->copy()->addMonthNoOverflow()->equalTo($overview['subscription']->period_ends_at));
    }

    public function test_zero_day_offer_requires_activation_and_creates_no_trial_invoice(): void
    {
        $tenantId = (int) Tenant::factory()->create()->id;
        $plan = $this->plan(['trial_days' => 0]);
        $subscription = $this->billing->enroll($tenantId, (int) $plan->id);
        $this->billing->processCycle($tenantId);

        self::assertNull($subscription->trial_ends_at);
        self::assertSame('activation_required', $this->billing->overview($tenantId)['service_access']['state']);
        self::assertSame(0, SubscriptionInvoice::query()->where('tenant_id', $tenantId)->count());
        self::assertSame('activation', $this->billing->quote($tenantId, (int) $plan->id)['kind']);
    }

    public function test_paid_grace_uses_the_accepted_terms_before_the_cycle_worker_runs(): void
    {
        $this->travelTo(Carbon::parse('2026-01-01 10:00:00'));
        $tenant = Tenant::factory()->create();
        $tenantId = (int) $tenant->id;
        $plan = $this->plan(['price' => '200.00', 'grace_days' => 7]);
        $target = $this->plan(['price' => '100.00', 'grace_days' => 0]);
        $this->activate($tenant, $plan);
        app(TenantSettingServiceInterface::class)->update($tenantId, ['vendor_marketplace_enabled' => true]);
        $quote = $this->billing->quote($tenantId, (int) $target->id);
        $this->billing->requestChange($tenantId, $quote['quote_id'], (string) Str::uuid());

        $vendor = Vendor::factory()->create(['is_active' => 1]);
        TenantVendor::factory()->create(['tenant_id' => $tenantId, 'vendor_id' => $vendor->id]);
        $offer = Product::factory()->create(['tenant_id' => $tenantId, 'vendor_id' => $vendor->id, 'status' => 2, 'published_at' => now()]);
        $offer->variants()->update(['price' => '10.00']);
        $subscription = $this->billing->overview($tenantId)['subscription'];
        $paidDeadline = $subscription->period_ends_at;
        $graceDeadline = $paidDeadline->copy()->addDays(7);

        $this->travelTo($paidDeadline);
        $grace = $this->billing->overview($tenantId)['service_access'];
        self::assertSame('grace', $grace['state']);
        self::assertSame($graceDeadline->toIso8601String(), $grace['grace_ends_at']);
        self::assertTrue(Product::published()->whereKey($offer->id)->exists());
        self::assertSame(1, SubscriptionInvoice::query()->where('tenant_id', $tenantId)->count());

        $this->travelTo($graceDeadline);
        self::assertSame('sales_restricted', $this->billing->overview($tenantId)['service_access']['state']);
        self::assertFalse(Product::published()->whereKey($offer->id)->exists());
    }

    public function test_service_terms_migration_preserves_recorded_paid_grace_and_excludes_legacy_trial_grace(): void
    {
        $plan = $this->plan();
        $recordedTenant = Tenant::factory()->create();
        $fallbackTenant = Tenant::factory()->create();
        $trialTenant = Tenant::factory()->create();
        $this->activate($recordedTenant, $plan);
        $this->activate($fallbackTenant, $plan);

        $recorded = $this->billing->overview((int) $recordedTenant->id)['subscription'];
        $recordedDeadline = $recorded->period_ends_at->copy()->addDays(2);
        $recorded->update(['status' => SubscriptionStatus::PAST_DUE, 'grace_ends_at' => $recordedDeadline]);
        $fallback = $this->billing->overview((int) $fallbackTenant->id)['subscription'];
        $trial = $this->billing->enroll((int) $trialTenant->id, (int) $plan->id);
        $trial->update(['status' => SubscriptionStatus::SUSPENDED, 'grace_ends_at' => $trial->period_ends_at->copy()->addDays(7)]);

        $migration = require __DIR__.'/../../Database/migrations/2026_11_19_051000_add_service_terms_to_tenant_subscriptions_table.php';
        $migration->down();
        $migration->up();

        self::assertTrue($recorded->fresh()->paid_grace_ends_at->equalTo($recordedDeadline));
        self::assertTrue($fallback->fresh()->paid_grace_ends_at->equalTo($fallback->period_ends_at->copy()->addDays(7)));
        self::assertNull($trial->fresh()->paid_grace_ends_at);
    }

    public function test_new_merchant_intent_rejects_stale_quotes_but_preserves_an_accepted_replay(): void
    {
        $tenant = Tenant::factory()->create();
        $tenantId = (int) $tenant->id;
        $plan = $this->plan(['price' => '200.00']);
        $higher = $this->plan(['price' => '300.00']);
        $lower = $this->plan(['price' => '100.00']);
        $this->activate($tenant, $plan);

        $upgrade = $this->billing->quote($tenantId, (int) $higher->id);
        $downgrade = $this->billing->quote($tenantId, (int) $lower->id);
        $key = (string) Str::uuid();
        $accepted = $this->billing->requestChange($tenantId, $downgrade['quote_id'], $key);

        self::assertSame($accepted, $this->billing->requestChange($tenantId, $downgrade['quote_id'], $key));
        try {
            $this->billing->requestChange($tenantId, $upgrade['quote_id'], (string) Str::uuid());
            self::fail('A stale quote must not replace the accepted scheduled change.');
        } catch (ValidationException $exception) {
            self::assertSame('quote_stale', $exception->errors()['code']);
        }
        self::assertSame($lower->id, $this->billing->overview($tenantId)['subscription']->pending_plan_id);
    }

    public function test_conflicting_payment_evidence_preserves_newer_cancellation_and_can_be_reconciled_after_revocation(): void
    {
        $tenant = Tenant::factory()->create();
        $tenantId = (int) $tenant->id;
        $plan = $this->plan();
        $higher = $this->plan(['price' => '200.00']);
        $this->activate($tenant, $plan);
        $this->travel(1)->days();
        $quote = $this->billing->quote($tenantId, (int) $higher->id);
        $change = $this->billing->requestChange($tenantId, $quote['quote_id'], (string) Str::uuid());
        $this->billing->cancel($tenantId, true);

        $invoice = $this->billing->testPayment($tenantId, $change['invoice_id'], (string) Str::uuid(), true);
        $current = $this->billing->overview($tenantId)['subscription'];
        self::assertSame(BillingInvoiceStatus::PAID, $invoice->status);
        self::assertSame('paid_unprovisioned', $current->exception_code);
        self::assertTrue($current->cancel_at_period_end);
        self::assertSame($plan->id, $current->plan_id);

        $this->billing->cancel($tenantId, false);
        $result = $this->billing->reconcilePaidInvoice($tenantId, (int) $invoice->id);
        self::assertSame($higher->id, $result->plan_id);
        self::assertNull($result->exception_code);
    }

    public function test_expired_quote_cannot_be_confirmed(): void
    {
        $tenant = Tenant::factory()->create();
        $plan = $this->plan();
        $this->billing->enroll((int) $tenant->id, (int) $plan->id);
        $quote = $this->billing->quote((int) $tenant->id, (int) $plan->id);
        $this->travel(16)->minutes();
        $this->expectException(ValidationException::class);
        $this->billing->requestChange((int) $tenant->id, $quote['quote_id'], (string) Str::uuid());
    }

    public function test_fresh_activation_replaces_an_expired_declined_invoice_and_preserves_exact_replays(): void
    {
        $tenantId = (int) Tenant::factory()->create()->id;
        $plan = $this->plan();
        $this->billing->enroll($tenantId, (int) $plan->id);
        $firstQuote = $this->billing->quote($tenantId, (int) $plan->id);
        $firstKey = (string) Str::uuid();
        $firstChange = $this->billing->requestChange($tenantId, $firstQuote['quote_id'], $firstKey);
        $declineEvent = (string) Str::uuid();
        $firstInvoice = $this->billing->testPayment($tenantId, $firstChange['invoice_id'], $declineEvent, false);

        $anotherQuote = $this->billing->quote($tenantId, (int) $plan->id);
        try {
            $this->billing->requestChange($tenantId, $anotherQuote['quote_id'], (string) Str::uuid());
            self::fail('A payable invoice must remain actionable until its terms change or service window ends.');
        } catch (ValidationException $exception) {
            self::assertSame('pending_invoice', $exception->errors()['code']);
        }

        $this->travelTo($firstInvoice->period_ends_at);
        try {
            $this->billing->testPayment($tenantId, (int) $firstInvoice->id, (string) Str::uuid(), true);
            self::fail('An expired invoice must reject a new payment.');
        } catch (ValidationException $exception) {
            self::assertSame('invoice_stale', $exception->errors()['code']);
        }

        $replacementQuote = $this->billing->quote($tenantId, (int) $plan->id);
        $replacementKey = (string) Str::uuid();
        $replacement = $this->billing->requestChange($tenantId, $replacementQuote['quote_id'], $replacementKey);
        self::assertNotSame($firstChange['invoice_id'], $replacement['invoice_id']);
        self::assertSame($firstChange, $this->billing->requestChange($tenantId, $firstQuote['quote_id'], $firstKey));
        self::assertSame($replacement, $this->billing->requestChange($tenantId, $replacementQuote['quote_id'], $replacementKey));
        self::assertSame(BillingInvoiceStatus::VOID, $this->billing->testPayment($tenantId, (int) $firstInvoice->id, $declineEvent, false)->status);
        self::assertSame('invoice_expired', $firstInvoice->fresh()->failure_code);
        self::assertSame(1, SubscriptionPaymentEvent::query()->where('invoice_id', $firstInvoice->id)->count());

        $audit = SubscriptionAuditEntry::query()->where('tenant_id', $tenantId)->where('action', 'invoice_voided')->sole();
        self::assertSame('invoice_expired', $audit->data['reason']);
        self::assertSame($replacementQuote['quote_id'], $audit->data['replacement_quote_id']);
        self::assertSame(BillingInvoiceStatus::PAID, $this->billing->testPayment($tenantId, $replacement['invoice_id'], (string) Str::uuid(), true)->status);
    }

    public function test_fresh_activation_replaces_an_unpaid_live_invoice_at_its_checkout_deadline(): void
    {
        config(['subscription.tax.version' => 'test-policy', 'subscription.tax.mode' => 'zero', 'subscription.tax.rate' => '0']);
        $this->travelTo(Carbon::parse('2026-01-01 10:00:00'));
        $tenantId = (int) Tenant::factory()->create()->id;
        $plan = $this->plan(['is_test' => 0, 'trial_days' => 0]);
        $this->billing->enroll($tenantId, (int) $plan->id);
        $quote = $this->billing->quote($tenantId, (int) $plan->id);
        $change = $this->billing->requestChange($tenantId, $quote['quote_id'], (string) Str::uuid());
        $invoice = $this->billing->invoice($tenantId, $change['invoice_id']);

        self::assertTrue($this->billing->canCollectInvoice($tenantId, $invoice));
        $this->travelTo(Carbon::parse($quote['payment_deadline']));
        self::assertFalse($this->billing->canCollectInvoice($tenantId, $invoice));

        $newQuote = $this->billing->quote($tenantId, (int) $plan->id);
        $replacement = $this->billing->requestChange($tenantId, $newQuote['quote_id'], (string) Str::uuid());
        self::assertNotSame($invoice->id, $replacement['invoice_id']);
        self::assertSame(BillingInvoiceStatus::VOID, $invoice->fresh()->status);
        self::assertSame('invoice_expired', $invoice->fresh()->failure_code);
    }

    public function test_a_legacy_unpaid_status_cannot_hide_captured_evidence_from_invoice_recovery(): void
    {
        $tenantId = (int) Tenant::factory()->create()->id;
        $plan = $this->plan();
        $this->billing->enroll($tenantId, (int) $plan->id);
        $quote = $this->billing->quote($tenantId, (int) $plan->id);
        $change = $this->billing->requestChange($tenantId, $quote['quote_id'], (string) Str::uuid());
        $invoice = $this->billing->invoice($tenantId, $change['invoice_id']);
        $evidence = SubscriptionPaymentEvent::query()->create([
            'tenant_id' => $tenantId, 'invoice_id' => $invoice->id, 'provider' => 'test', 'event_id' => (string) Str::uuid(),
            'currency_code' => $invoice->currency_code, 'amount' => $invoice->total, 'succeeded' => 1,
        ]);
        $this->travelTo($invoice->period_ends_at);

        $fresh = $this->billing->quote($tenantId, (int) $plan->id);
        try {
            $this->billing->requestChange($tenantId, $fresh['quote_id'], (string) Str::uuid());
            self::fail('A captured invoice must continue to block recovery.');
        } catch (ValidationException $exception) {
            self::assertSame('pending_invoice', $exception->errors()['code']);
        }

        self::assertSame(BillingInvoiceStatus::PENDING, $invoice->fresh()->status);
        self::assertTrue($evidence->fresh()->succeeded);
        self::assertSame(1, SubscriptionInvoice::query()->where('tenant_id', $tenantId)->count());
    }

    public function test_upgrade_proration_uses_exact_decimal_money(): void
    {
        $this->travelTo(Carbon::parse('2026-01-01 00:00:00'));
        $tenant = Tenant::factory()->create();
        $first = $this->plan(['price' => '100.00']);
        $this->activate($tenant, $first);
        $this->travel(15)->days();
        $higher = $this->plan(['price' => '200.00']);
        $quote = $this->billing->quote((int) $tenant->id, (int) $higher->id);
        self::assertSame('upgrade', $quote['kind']);
        self::assertSame('51.61', $quote['total']);
    }

    public function test_downgrade_waits_until_the_current_period_ends(): void
    {
        $tenant = Tenant::factory()->create();
        $first = $this->plan(['price' => '200.00']);
        $this->activate($tenant, $first);
        $lower = $this->plan(['price' => '100.00']);
        $quote = $this->billing->quote((int) $tenant->id, (int) $lower->id);
        $change = $this->billing->requestChange((int) $tenant->id, $quote['quote_id'], (string) Str::uuid());
        self::assertSame('scheduled', $change['kind']);
        self::assertNull($change['invoice_id']);
        $subscription = $this->billing->overview((int) $tenant->id)['subscription'];
        self::assertSame($first->id, $subscription->plan_id);
        self::assertSame($lower->id, $subscription->pending_plan_id);
    }

    public function test_lower_order_cap_is_scheduled_even_when_price_increases(): void
    {
        $tenant = Tenant::factory()->create();
        $first = $this->plan(['price' => '100.00', 'max_orders' => null]);
        $this->activate($tenant, $first);
        $restricted = $this->plan(['price' => '200.00', 'max_orders' => 5]);

        $quote = $this->billing->quote((int) $tenant->id, (int) $restricted->id);

        self::assertSame('scheduled', $quote['kind']);
        self::assertSame($first->id, $this->billing->overview((int) $tenant->id)['subscription']->plan_id);
    }

    public function test_early_renewal_waits_for_the_paid_term_boundary_and_preserves_month_end_anchor(): void
    {
        $this->travelTo(Carbon::parse('2026-01-31 12:00:00'));
        $tenant = Tenant::factory()->create();
        $tenantId = (int) $tenant->id;
        $first = $this->activate($tenant, $this->plan());
        $this->travelTo($first->period_ends_at->copy()->subDays(2));
        $invoice = $this->billing->earlyRenewal($tenantId);

        self::assertSame($invoice->id, $this->billing->earlyRenewal($tenantId)->id);
        self::assertSame('2026-03-31', $invoice->period_ends_at->toDateString());
        $this->billing->testPayment($tenantId, (int) $invoice->id, (string) Str::uuid(), true);
        $current = $this->billing->overview($tenantId)['subscription'];
        self::assertSame($invoice->id, $current->prepaid_invoice_id);
        self::assertTrue($current->period_ends_at->equalTo($invoice->period_starts_at));

        $this->travelTo($invoice->period_starts_at);
        $this->billing->processCycle($tenantId);
        $this->billing->processCycle($tenantId);
        $current = $this->billing->overview($tenantId)['subscription'];
        self::assertNull($current->prepaid_invoice_id);
        self::assertTrue($current->period_ends_at->equalTo($invoice->period_ends_at));
        self::assertSame(2, SubscriptionInvoice::query()->where('tenant_id', $tenantId)->count());
    }

    public function test_effective_scheduled_cancellation_cannot_be_revoked_by_worker_delay(): void
    {
        $tenant = Tenant::factory()->create();
        $tenantId = (int) $tenant->id;
        $this->activate($tenant, $this->plan());
        $subscription = $this->billing->cancel($tenantId, true);
        $this->travelTo($subscription->period_ends_at);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->billing->cancel($tenantId, false);
    }

    #[TestWith(['claim'])]
    #[TestWith(['bind'])]
    public function test_refused_automatic_payment_claim_or_binding_cannot_authorize_a_charge(string $step): void
    {
        $tenant = Tenant::factory()->create();
        $invoice = $this->activate($tenant, $this->plan());
        $sessions = app(SubscriptionPaymentSessionRepositoryInterface::class);
        $reference = (string) Str::uuid();
        SubscriptionPaymentSession::saving(static fn (SubscriptionPaymentSession $session) => $step === 'bind' && ! $session->exists);
        try {
            $sessions->startAttempt($tenant->id, $invoice->id, [
                'public_id' => $reference, 'is_automatic' => 1, 'integration_id' => 123,
                'status' => HostedPaymentSessionStatus::STARTING,
            ]);
            $sessions->bindVerifiedReference('CJ-SUB-'.$reference, '902');
            self::fail('Only a persisted automatic attempt may bind a provider reference.');
        } catch (\RuntimeException $error) {
            self::assertSame('SubscriptionPaymentSession write was rejected.', $error->getMessage());
        }
        self::assertSame($step === 'claim' ? 0 : 1, SubscriptionPaymentSession::count());
        self::assertFalse(SubscriptionPaymentSession::whereNotNull('provider_order_id')->exists());
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_verified_callback_is_retained_before_payment_attempt_can_be_bound(bool $veto): void
    {
        Queue::fake();
        $this->partialMock(PaymobGateway::class, fn ($gateway) => $gateway->shouldReceive('verifyWebhookSignature')->andReturnTrue());
        config(['subscription.paymob.integration_id' => 123]);
        $tenantId = (int) Tenant::factory()->create()->id;
        $plan = $this->plan(['is_test' => 0, 'trial_days' => 0]);
        $this->billing->enroll($tenantId, (int) $plan->id);
        $quote = $this->billing->quote($tenantId, (int) $plan->id);
        $invoiceId = $this->billing->requestChange($tenantId, $quote['quote_id'], (string) Str::uuid())['invoice_id'];
        $request = Request::create('/api/webhooks/subscription-payments/paymob', 'POST', server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['type' => 'TRANSACTION', 'obj' => [
                'id' => 700, 'order' => ['id' => 900], 'integration_id' => 123, 'currency' => 'EGP',
                'amount_cents' => 10000, 'success' => true, 'pending' => false,
            ]], JSON_THROW_ON_ERROR));
        $payments = app(LiveSubscriptionPaymentInterface::class);
        $payments->handlePaymobCallback($request);
        $observation = SubscriptionProviderObservation::query()->sole();
        $payments->processObservation((int) $observation->id);
        self::assertNull($observation->fresh()->processed_at);

        SubscriptionPaymentSession::create(['tenant_id' => $tenantId, 'invoice_id' => $invoiceId,
            'public_id' => (string) Str::uuid(), 'provider_order_id' => '900', 'integration_id' => 123,
            'status' => HostedPaymentSessionStatus::STARTING]);
        if ($veto) {
            SubscriptionProviderObservation::updating(static function (SubscriptionProviderObservation $observation) use (&$veto): bool {
                return ! $veto || ! $observation->isDirty('processed_at');
            });
            try {
                $payments->processObservation((int) $observation->id);
                self::fail('Expected the rejected callback receipt to abort settlement.');
            } catch (\RuntimeException $error) {
                self::assertSame('SubscriptionProviderObservation write was rejected.', $error->getMessage());
            }
            self::assertNull($observation->fresh()->processed_at);
            self::assertNull(SubscriptionPaymentSession::sole()->resolved_at);
            self::assertSame(0, SubscriptionPaymentEvent::count());
            $veto = false;
        }
        $payments->processObservation((int) $observation->id);
        $payments->processObservation((int) $observation->id);

        self::assertNotNull($observation->fresh()->processed_at);
        self::assertSame(BillingInvoiceStatus::PAID, $this->billing->invoice($tenantId, (int) $invoiceId)->status);
        self::assertSame(1, SubscriptionPaymentEvent::query()->where('event_id', '700')->count());
    }

    public function test_cycle_retry_creates_one_invoice_and_restricts_new_sales_after_grace(): void
    {
        $tenant = Tenant::factory()->create();
        $plan = $this->plan();
        $this->activate($tenant, $plan);
        $this->travel(33)->days();
        $this->billing->processCycle((int) $tenant->id);
        $this->billing->processCycle((int) $tenant->id);
        self::assertSame(2, SubscriptionInvoice::count());
        self::assertTrue(app(EntitlementServiceInterface::class)->canStartSales((int) $tenant->id));
        $this->travel(10)->days();
        $this->billing->processCycle((int) $tenant->id);
        self::assertFalse(app(EntitlementServiceInterface::class)->canStartSales((int) $tenant->id));
        self::assertSame(1, (int) $tenant->fresh()->is_active, 'Servicing is preserved; billing does not suspend the tenant identity.');
    }

    public function test_cycle_replaces_a_superseded_uncaptured_renewal_once(): void
    {
        $tenant = Tenant::factory()->create();
        $tenantId = (int) $tenant->id;
        $plan = $this->plan();
        $first = $this->activate($tenant, $plan);
        $this->travelTo($first->paid_at->copy()->addMonthNoOverflow());
        $this->billing->processCycle($tenantId);
        $renewal = SubscriptionInvoice::query()->where('tenant_id', $tenantId)->where('status', BillingInvoiceStatus::PENDING->value)->sole();

        $this->billing->cancel($tenantId, true);
        $this->billing->cancel($tenantId, false);
        $this->billing->processCycle($tenantId);
        $this->billing->processCycle($tenantId);

        $replacement = SubscriptionInvoice::query()->where('tenant_id', $tenantId)->where('status', BillingInvoiceStatus::PENDING->value)->sole();
        self::assertNotSame($renewal->id, $replacement->id);
        self::assertTrue($renewal->period_starts_at->equalTo($replacement->period_starts_at));
        self::assertSame(BillingInvoiceStatus::VOID, $renewal->fresh()->status);
        self::assertSame('invoice_superseded', $renewal->fresh()->failure_code);
        self::assertSame(3, SubscriptionInvoice::query()->where('tenant_id', $tenantId)->count());
        $noticeInvoiceIds = SubscriptionNotice::query()->where('tenant_id', $tenantId)->where('action', 'renewal_due')
            ->orderBy('id')->get()->map(fn (SubscriptionNotice $notice): int => (int) $notice->data['invoice_id'])->all();
        self::assertSame([(int) $renewal->id, (int) $replacement->id], $noticeInvoiceIds);
        self::assertSame(BillingInvoiceStatus::PAID, $this->billing->testPayment($tenantId, (int) $replacement->id, (string) Str::uuid(), true)->status);
    }

    public function test_cancellation_preserves_paid_access_until_period_end(): void
    {
        $tenant = Tenant::factory()->create();
        $plan = $this->plan();
        $this->activate($tenant, $plan);
        $this->billing->cancel((int) $tenant->id, true);
        self::assertTrue(app(EntitlementServiceInterface::class)->canStartSales((int) $tenant->id));
        $this->travel(33)->days();
        $this->billing->processCycle((int) $tenant->id);
        self::assertSame(SubscriptionStatus::CANCELLED, $this->billing->overview((int) $tenant->id)['subscription']->status);
        self::assertFalse(app(EntitlementServiceInterface::class)->canStartSales((int) $tenant->id));
    }

    public function test_test_adapter_cannot_capture_in_production(): void
    {
        $tenant = Tenant::factory()->create();
        $plan = $this->plan();
        $this->billing->enroll((int) $tenant->id, (int) $plan->id);
        $quote = $this->billing->quote((int) $tenant->id, (int) $plan->id);
        $change = $this->billing->requestChange((int) $tenant->id, $quote['quote_id'], (string) Str::uuid());
        $this->app['env'] = 'production';
        $this->expectException(ValidationException::class);
        $this->billing->testPayment((int) $tenant->id, $change['invoice_id'], (string) Str::uuid(), true);
    }

    public function test_quota_violations_do_not_change_existing_subscription(): void
    {
        $tenant = Tenant::factory()->create();
        $plan = $this->plan(['max_products' => 0]);
        $this->billing->enroll((int) $tenant->id, (int) $plan->id);
        $this->expectException(ValidationException::class);
        app(EntitlementServiceInterface::class)->assertCapacity((int) $tenant->id, 'products');
    }

    public function test_paid_but_unprovisioned_invoice_is_preserved_and_recoverable(): void
    {
        $tenant = Tenant::factory()->create();
        $large = $this->plan(['max_products' => 10]);
        $small = $this->plan(['max_products' => 1]);
        $this->billing->enroll((int) $tenant->id, (int) $large->id);
        $quote = $this->billing->quote((int) $tenant->id, (int) $small->id);
        $change = $this->billing->requestChange((int) $tenant->id, $quote['quote_id'], (string) Str::uuid());
        Product::factory()->create(['tenant_id' => $tenant->id]);
        $extra = Product::factory()->create(['tenant_id' => $tenant->id]);
        $invoice = $this->billing->testPayment((int) $tenant->id, $change['invoice_id'], (string) Str::uuid(), true);
        self::assertSame(BillingInvoiceStatus::PAID, $invoice->status);
        $subscription = $this->billing->overview((int) $tenant->id)['subscription'];
        self::assertSame('paid_unprovisioned', $subscription->exception_code);
        self::assertSame($large->id, $subscription->plan_id);
        $extra->delete();
        $reconciled = $this->billing->reconcilePaidInvoice((int) $tenant->id, $invoice->id);
        self::assertNull($reconciled->exception_code);
        self::assertSame($small->id, $reconciled->plan_id);
        self::assertSame(1, SubscriptionPaymentEvent::count());
    }

    public function test_old_paid_invoice_cannot_roll_back_a_later_upgrade(): void
    {
        $tenant = Tenant::factory()->create();
        $first = $this->plan();
        $old = $this->activate($tenant, $first);
        $higher = $this->plan(['price' => '200.00']);
        $quote = $this->billing->quote((int) $tenant->id, (int) $higher->id);
        $change = $this->billing->requestChange((int) $tenant->id, $quote['quote_id'], (string) Str::uuid());
        $this->billing->testPayment((int) $tenant->id, $change['invoice_id'], (string) Str::uuid(), true);
        try {
            $this->billing->reconcilePaidInvoice((int) $tenant->id, $old->id);
            self::fail('Old bill replaced current package.');
        } catch (ValidationException) {
        }
        self::assertSame($higher->id, $this->billing->overview((int) $tenant->id)['subscription']->plan_id);
    }

    public function test_scheduled_downgrade_revalidates_usage_and_can_be_cancelled(): void
    {
        $tenant = Tenant::factory()->create();
        $large = $this->plan(['max_products' => 10]);
        $this->activate($tenant, $large);
        $small = $this->plan(['max_products' => 1]);
        $quote = $this->billing->quote((int) $tenant->id, (int) $small->id);
        $this->billing->requestChange((int) $tenant->id, $quote['quote_id'], (string) Str::uuid());
        Product::factory()->count(2)->create(['tenant_id' => $tenant->id]);
        $this->travel(33)->days();
        $this->billing->processCycle((int) $tenant->id);
        $subscription = $this->billing->overview((int) $tenant->id)['subscription'];
        self::assertSame('scheduled_change_blocked', $subscription->exception_code);
        self::assertSame($large->id, $subscription->plan_id);
        self::assertSame(1, SubscriptionInvoice::count());
        $this->billing->cancelScheduledChange((int) $tenant->id);
        $this->billing->processCycle((int) $tenant->id);
        self::assertSame(2, SubscriptionInvoice::count());
        self::assertNull($this->billing->overview((int) $tenant->id)['subscription']->pending_plan_id);
    }

    public function test_new_plan_version_retires_old_offer_without_changing_existing_contract(): void
    {
        $tenant = Tenant::factory()->create();
        $first = $this->plan(['slug' => 'versioned']);
        $this->activate($tenant, $first);
        $second = $this->plan(['slug' => 'versioned', 'version' => 2, 'price' => '200.00']);
        self::assertFalse($first->fresh()->is_active);
        self::assertSame($first->id, $this->billing->overview((int) $tenant->id)['subscription']->plan_id);
        self::assertSame('100.00', $this->billing->overview((int) $tenant->id)['subscription']->plan->price);
        self::assertSame([$second->id], $this->billing->plans(true)->pluck('id')->all());
    }

    public function test_currency_and_cycle_change_is_quoted_at_renewal_without_conversion(): void
    {
        $tenant = Tenant::factory()->create();
        $monthly = $this->plan();
        $this->activate($tenant, $monthly);
        $annual = $this->plan(['currency_code' => 'USD', 'billing_cycle' => 2, 'price' => '25.00']);
        $quote = $this->billing->quote((int) $tenant->id, (int) $annual->id);
        self::assertSame('scheduled', $quote['kind']);
        self::assertSame('25.00', $quote['total']);
        self::assertSame('USD', $quote['currency_code']);
        self::assertSame('EGP', $this->billing->overview((int) $tenant->id)['subscription']->plan->currency_code);
    }

    public function test_free_package_activation_and_renewal_do_not_require_payment_evidence(): void
    {
        $tenant = Tenant::factory()->create();
        $plan = $this->plan(['price' => '0.00']);
        $this->billing->enroll((int) $tenant->id, (int) $plan->id);
        $quote = $this->billing->quote((int) $tenant->id, (int) $plan->id);
        $change = $this->billing->requestChange((int) $tenant->id, $quote['quote_id'], (string) Str::uuid());
        self::assertSame(BillingInvoiceStatus::PAID, SubscriptionInvoice::findOrFail($change['invoice_id'])->status);
        self::assertSame(0, SubscriptionPaymentEvent::count());
        $this->travel(32)->days();
        $this->billing->processCycle((int) $tenant->id);
        $this->billing->processCycle((int) $tenant->id);
        self::assertSame(SubscriptionStatus::ACTIVE, $this->billing->overview((int) $tenant->id)['subscription']->status);
        self::assertSame(2, SubscriptionInvoice::count());
        self::assertTrue(app(EntitlementServiceInterface::class)->canStartSales((int) $tenant->id));
    }

    public function test_product_writes_enforce_quota_but_preserve_existing_catalog_servicing(): void
    {
        $tenant = Tenant::factory()->create();
        $plan = $this->plan(['max_products' => 1]);
        $this->billing->enroll((int) $tenant->id, (int) $plan->id);
        $product = Product::factory()->create(['tenant_id' => $tenant->id]);
        try {
            Product::factory()->create(['tenant_id' => $tenant->id]);
            self::fail('Product quota bypassed.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('max_products', $e->errors());
            self::assertSame('capacity_exceeded', $e->errors()['code']);
        }
        self::assertSame(1, Product::where('tenant_id', $tenant->id)->count());
        $this->travel(15)->days();
        $product->update(['sort_order' => 5]);
        self::assertSame(5, $product->fresh()->sort_order);
        $product->delete();
        self::assertSame(0, Product::where('tenant_id', $tenant->id)->count());
    }

    public function test_staff_reactivation_and_restoration_cannot_bypass_seat_limits(): void
    {
        $tenant = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $owner = TenantAdmin::factory()->owner()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $active = TenantAdmin::factory()->create(['tenant_id' => $tenant->id]);
        $inactive = TenantAdmin::factory()->inactive()->create(['tenant_id' => $tenant->id]);
        $removed = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'deleted_by_user_at' => now()]);
        $this->billing->enroll((int) $tenant->id, (int) $this->plan(['max_staff' => 2])->id);
        app(TenantContextInterface::class)->initialize($tenant, Surface::TENANT_ADMIN, Origin::AUTH_CLAIM);
        $this->actingAs($owner, 'tenant-api');
        $staff = app(TenantAdminServiceInterface::class);
        foreach ([fn () => $staff->toggleIsActive((int) $inactive->id, (int) $tenant->id), fn () => $staff->restoreTenantAdminAccount((int) $removed->id, (int) $tenant->id)] as $operation) {
            try {
                $operation();
                self::fail('Seat quota bypassed.');
            } catch (ValidationException $e) {
                self::assertArrayHasKey('max_staff', $e->errors());
            }
        }
        self::assertSame(0, (int) $inactive->fresh()->is_active);
        self::assertNotNull($removed->fresh()->deleted_by_user_at);
        $staff->toggleIsActive((int) $active->id, (int) $tenant->id);
        $staff->toggleIsActive((int) $inactive->id, (int) $tenant->id);
        self::assertSame(1, (int) $inactive->fresh()->is_active);
    }

    public function test_confirmed_marketplace_exit_blocks_new_seller_exposure_until_cancelled(): void
    {
        $tenant = Tenant::factory()->create();
        $market = $this->plan(['price' => '200.00']);
        $this->activate($tenant, $market);
        $store = $this->plan(['price' => '100.00', 'marketplace_enabled' => 0, 'max_vendors' => 0]);
        $quote = $this->billing->quote((int) $tenant->id, (int) $store->id);
        $this->billing->requestChange((int) $tenant->id, $quote['quote_id'], (string) Str::uuid());
        $entitlements = app(EntitlementServiceInterface::class);
        self::assertFalse($entitlements->marketplaceAllowed((int) $tenant->id));
        try {
            $entitlements->assertCapacity((int) $tenant->id, 'vendors');
            self::fail('New seller exposure during closing.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('subscription', $e->errors());
        }
        self::assertTrue($entitlements->canStartSales((int) $tenant->id), 'First-party Store commerce still works.');
        $vendor = Vendor::factory()->create(['is_active' => 1]);
        TenantVendor::factory()->create(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id]);
        $own = Product::factory()->create(['tenant_id' => $tenant->id, 'status' => 2, 'published_at' => now()]);
        $own->variants()->update(['price' => '10.00']);
        $external = Product::factory()->create(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'status' => 2, 'published_at' => now()]);
        $external->variants()->update(['price' => '10.00']);
        self::assertSame([$own->id], Product::published()->pluck('id')->all());
        $this->billing->cancelScheduledChange((int) $tenant->id);
        self::assertTrue($entitlements->marketplaceAllowed((int) $tenant->id));
        self::assertSame(2, Product::published()->count());
    }
}
