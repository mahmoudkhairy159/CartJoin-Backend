<?php

declare(strict_types=1);

namespace Modules\Subscription\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Subscription\App\Contracts\MerchantApplicationLifecycleReadInterface;
use Modules\Subscription\App\Contracts\MerchantOnboardingServiceInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Tenant\App\Contracts\MerchantLifecycleReadInterface;
use Modules\Tenant\App\Contracts\MerchantLifecycleWriteInterface;
use Tests\TestCase;

final class MerchantApplicationLifecycleEvidenceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function clock(string $time): void
    {
        $time = CarbonImmutable::parse($time);
        CarbonImmutable::setTestNow($time);
        Carbon::setTestNow($time);
    }

    private function data(): array
    {
        return ['business_name' => 'Private application name', 'owner_name' => 'Private owner name',
            'phone' => '+201012345678', 'email' => 'private-owner@example.test', 'requested_mode' => 2,
            'idempotency_key' => (string) Str::uuid()];
    }

    private function plan(): int
    {
        return (int) app(SubscriptionServiceInterface::class)->createPlan(['slug' => 'source-marketplace', 'version' => 1,
            'billing_cycle' => 1, 'currency_code' => 'EGP', 'price' => '100.00', 'trial_days' => 14, 'grace_days' => 7,
            'max_products' => 100, 'max_vendors' => 10, 'max_staff' => 10, 'marketplace_enabled' => 1,
            'is_published' => 1, 'is_active' => 1, 'is_test' => 1, 'en' => ['name' => 'Test source package'],
            'ar' => ['name' => 'باقة تجريبية']])->id;
    }

    public function test_actual_submission_and_atomic_provisioning_bind_scope_only_after_retained_observation(): void
    {
        $this->clock('2026-11-20T09:00:00.900000Z');
        config(['subscription.test_adapter_enabled' => true]);
        $service = app(MerchantOnboardingServiceInterface::class);
        $data = $this->data();
        $application = $service->submit($data);
        $this->assertSame($application->id, $service->submit($data)->id);
        $this->clock('2026-11-20T12:00:00.100000Z');
        $approved = $service->approve($application->id, $this->plan(), 1, 'Private review details remain private');
        $read = app(MerchantApplicationLifecycleReadInterface::class);
        $from = CarbonImmutable::parse('2026-11-01');
        $to = CarbonImmutable::parse('2026-12-01');
        $earlier = $read->applicationsBatch((int) $approved->tenant_id, $from, $to, CarbonImmutable::parse('2026-11-20T11:00:00Z'));
        $this->assertSame([], $earlier->items);
        $globalEarlier = $read->applicationsBatch(null, $from, $to, CarbonImmutable::parse('2026-11-20T11:00:00Z'));
        $this->assertSame('submitted', $globalEarlier->items[0]['stage_as_of']);
        $this->assertNull($globalEarlier->items[0]['tenant_id']);
        $later = $read->applicationsBatch((int) $approved->tenant_id, $from, $to, CarbonImmutable::parse('2026-11-21'));
        $this->assertCount(1, $later->items);
        $this->assertSame('provisioned', $later->items[0]['stage_as_of']);
        $this->assertTrue($later->items[0]['provisioned']['first_proven']);
        $this->assertFalse($later->items[0]['is_test']); // A test offer is not an entity-identity label.
        $business = app(MerchantLifecycleReadInterface::class)->forTenants([(int) $approved->tenant_id], CarbonImmutable::parse('2026-11-21'))[(int) $approved->tenant_id];
        $this->assertSame('application_provisioned', $business['inception_kind']);
        $this->assertSame('marketplace', $business['mode_at_inception']);
        $this->assertSame('marketplace', $business['state_as_of']['mode']);
        $encoded = json_encode($later->items, JSON_THROW_ON_ERROR);
        foreach ([$data['business_name'], $data['owner_name'], $data['phone'], $data['email'], $application->reference, 'Private review details'] as $private) {
            $this->assertStringNotContainsString($private, $encoded);
        }
    }

    public function test_repeated_rejection_does_not_move_original_recorded_stage_or_invent_review_steps(): void
    {
        $this->clock('2026-11-20T09:00:00.900000Z');
        $service = app(MerchantOnboardingServiceInterface::class);
        $application = $service->submit($this->data());
        $this->clock('2026-11-20T10:00:00.100000Z');
        $service->reject($application->id, 1, 'First reviewed rejection');
        $this->clock('2026-11-20T11:00:00.100000Z');
        $service->reject($application->id, 1, 'Repeated request different notes');
        $batch = app(MerchantApplicationLifecycleReadInterface::class)->applicationsBatch(null,
            CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-11-21'));
        $this->assertSame('rejected', $batch->items[0]['stage_as_of']);
        $this->assertSame('2026-11-20T10:00:00.100000+00:00', $batch->items[0]['rejected']['occurred_at']);
        $this->assertSame(2, DB::table('merchant_application_lifecycle_events')->where('application_id', $application->id)->count());
    }

    public function test_source_binding_failure_rolls_back_entire_application_provisioning(): void
    {
        $this->clock('2026-11-20T09:00:00.900000Z');
        config(['subscription.test_adapter_enabled' => true]);
        $service = app(MerchantOnboardingServiceInterface::class);
        $application = $service->submit($this->data());
        $plan = $this->plan();
        $before = DB::table('tenants')->count();
        $this->mock(MerchantLifecycleWriteInterface::class)->shouldReceive('provisioned')->once()->andThrow(new \RuntimeException('Synthetic source failure'));
        try {
            $service->approve($application->id, $plan, 1, 'Reviewed for rollback proof');
            $this->fail('Provisioning must not partially commit.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Synthetic source failure', $error->getMessage());
        }
        $this->assertSame($before, DB::table('tenants')->count());
        $this->assertSame(0, DB::table('tenant_subscriptions')->count());
        $this->assertSame(0, DB::table('merchant_application_lifecycle_events')->where('kind', 3)->count());
        $this->assertSame(1, (int) DB::table('merchant_applications')->where('id', $application->id)->value('status'));
    }
}
