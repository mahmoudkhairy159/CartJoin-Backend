<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Contracts\MerchantFundingReadInterface;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementSettingServiceInterface;
use Modules\SettlementPayout\App\DTOs\SettlementGenerationData;
use Modules\SettlementPayout\App\DTOs\SettlementPeriod;
use Modules\SettlementPayout\App\Enums\SettlementCadence;
use Modules\SettlementPayout\App\Exceptions\SettlementCurrencyMismatchException;
use Modules\SettlementPayout\App\Jobs\CloseDueSettlementPeriodsJob;
use Modules\SettlementPayout\App\Jobs\DiscoverDueSettlementPeriodsJob;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

final class SettlementScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_scheduler_dispatches_only_approved_enabled_schedules_for_its_tenant(): void
    {
        $scheduled = collect($this->app->make(Schedule::class)->events())
            ->firstWhere('description', 'settlements:discover-due-periods');
        $this->assertNotNull($scheduled);
        $this->assertSame('*/15 * * * *', $scheduled->expression);

        [$tenantId, $vendorId] = $this->createSchedule('2026-07-01 12:00:00');
        [$otherTenantId] = $this->createSchedule('2026-07-01 12:00:00');
        $manual = Vendor::factory()->create();
        DB::table('tenant_vendor_settlement_settings')->insert([
            'tenant_id' => $tenantId, 'vendor_id' => $manual->id, 'currency_id' => Currency::factory()->create()->id,
            'cadence' => SettlementCadence::MANUAL->value, 'timezone' => 'UTC', 'is_enabled' => 1,
        ]);

        Bus::fake([CloseDueSettlementPeriodsJob::class]);
        (new DiscoverDueSettlementPeriodsJob($tenantId))->handle();

        Bus::assertDispatched(CloseDueSettlementPeriodsJob::class, fn ($job) => $job->tenantId === $tenantId && $job->vendorId === $vendorId);
        Bus::assertNotDispatched(CloseDueSettlementPeriodsJob::class, fn ($job) => $job->tenantId === $otherTenantId || $job->vendorId === $manual->id);
        Bus::assertDispatchedTimes(CloseDueSettlementPeriodsJob::class, 1);
    }

    public function test_schedule_catches_up_across_runs_without_overlapping_a_manual_window(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-19T14:00:00Z'));
        [$tenantId, $vendorId, $currencyId] = $this->createSchedule('2026-07-01 12:00:00');
        $generation = $this->app->make(SettlementGenerationServiceInterface::class);
        $generation->generate(new SettlementGenerationData($tenantId, $vendorId, $currencyId,
            new SettlementPeriod('2026-07-01T12:00:00Z', '2026-07-08T12:00:00Z', 'UTC'), scheduled: true));
        $settings = $this->app->make(SettlementSettingServiceInterface::class);
        $job = new CloseDueSettlementPeriodsJob($tenantId, $vendorId);

        $job->handle($settings);
        $this->assertDatabaseCount('settlements', CloseDueSettlementPeriodsJob::MAX_WINDOWS);
        $this->assertDatabaseHas('settlements', ['tenant_id' => $tenantId,
            'period_start' => '2026-06-29 00:00:00', 'period_end' => '2026-07-01 12:00:00']);
        $this->assertDatabaseHas('settlements', ['tenant_id' => $tenantId,
            'period_start' => '2026-07-08 12:00:00', 'period_end' => '2026-07-13 00:00:00']);
        $this->assertSame('2026-09-14 00:00:00', $settings->get($tenantId, $vendorId)->schedule_closed_through->toDateTimeString());

        $job->handle($settings);
        $expectedEnd = '2026-11-16 00:00:00';
        $this->assertSame($expectedEnd, $settings->get($tenantId, $vendorId)->schedule_closed_through->toDateTimeString());
        $windows = Settlement::where('tenant_id', $tenantId)->orderBy('period_start')->get();
        foreach ($windows->zip($windows->skip(1))->take($windows->count() - 1) as [$left, $right]) {
            $this->assertTrue($left->period_end->equalTo($right->period_start));
        }
        $job->handle($settings);
        $this->assertDatabaseCount('settlements', $windows->count());
    }

    public function test_new_close_rejects_unconfigured_currency_but_legacy_cannot_be_regenerated(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-19T14:00:00Z'));
        [$tenantId, $vendorId, $currencyId] = $this->createSchedule('2026-07-01 12:00:00');
        $generation = $this->app->make(SettlementGenerationServiceInterface::class);
        $sameWindow = new SettlementPeriod('2026-11-02T00:00:00Z', '2026-11-09T00:00:00Z', 'UTC');
        $originalData = new SettlementGenerationData($tenantId, $vendorId, $currencyId, $sameWindow, scheduled: true);
        $original = $generation->generate($originalData)->settlement;
        DB::table('tenant_vendor_settlement_settings')->where('tenant_id', $tenantId)
            ->update(['currency_id' => Currency::factory()->create()->id]);
        $unconfiguredCurrency = Currency::factory()->create()->id;

        $this->assertSame($original->id, $generation->generate($originalData)->settlement->id);
        $this->expectException(SettlementCurrencyMismatchException::class);
        $generation->generate(new SettlementGenerationData($tenantId, $vendorId, $unconfiguredCurrency,
            new SettlementPeriod('2026-11-09T00:00:00Z', '2026-11-16T00:00:00Z', 'UTC')));
    }

    public function test_finance_hold_survives_without_advancing_scheduled_cursor(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-19T14:00:00Z'));
        [$tenantId, $vendorId, $currencyId] = $this->createSchedule('2026-11-10 08:00:00');
        $order = Order::factory()->create(['tenant_id' => $tenantId, 'vendor_id' => $vendorId, 'currency_id' => $currencyId]);
        $item = OrderItem::factory()->create(['tenant_id' => $tenantId, 'order_id' => $order->id, 'vendor_id' => $vendorId]);
        DB::table('commission_capture_failures')->insert([
            'tenant_id' => $tenantId, 'vendor_id' => $vendorId, 'order_id' => $order->id,
            'order_item_id' => $item->id, 'failure_class' => \DomainException::class,
            'failure_reason' => 'Failed capture fixture', 'created_at' => '2026-11-10 09:00:00',
        ]);
        $this->mock(MerchantFundingReadInterface::class)->shouldReceive('forOrders')->twice()
            ->andReturn([$order->id => ['state' => 'observed', 'occurred_at' => '2026-11-10T10:00:00Z']]);

        $settings = $this->app->make(SettlementSettingServiceInterface::class);
        $job = new CloseDueSettlementPeriodsJob($tenantId, $vendorId);
        $job->handle($settings);
        $job->handle($settings);

        $this->assertNull($settings->get($tenantId, $vendorId)->schedule_closed_through);
        $this->assertDatabaseCount('settlement_finance_exceptions', 1);
        $this->assertDatabaseCount('settlements', 0);
    }

    public function test_legacy_schedule_waits_for_a_closing_day_and_can_seed_without_timestamps(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-19T14:00:00Z'));
        [$tenantId, $vendorId] = $this->createSchedule('2026-11-10 08:00:00');
        $row = DB::table('tenant_vendor_settlement_settings')->where('tenant_id', $tenantId);
        $row->update(['closing_day' => null, 'created_at' => null, 'updated_at' => null]);
        $settings = $this->app->make(SettlementSettingServiceInterface::class);
        $job = new CloseDueSettlementPeriodsJob($tenantId, $vendorId);
        $job->handle($settings);
        $this->assertNull($settings->get($tenantId, $vendorId)->schedule_closed_through);
        $this->assertDatabaseCount('settlements', 0);

        // An import may contain the schedule and its closing day without bookkeeping timestamps.
        $row->update(['closing_day' => 1]);
        $job->handle($settings);

        $this->assertDatabaseHas('settlements', ['tenant_id' => $tenantId,
            'period_start' => '2026-11-09 00:00:00', 'period_end' => '2026-11-16 00:00:00']);
        $this->assertSame('2026-11-16 00:00:00', $settings->get($tenantId, $vendorId)->schedule_closed_through->toDateTimeString());
    }

    public function test_settings_api_rejects_invalid_calendar_and_unknown_currency(): void
    {
        [$tenantId, $vendorId, $currencyId] = $this->createSchedule('2026-11-10 08:00:00');
        $role = TenantRole::create(['tenant_id' => $tenantId, 'permission_type' => 'all']);
        $admin = TenantAdmin::factory()->create(['tenant_id' => $tenantId, 'role_id' => $role->id, 'is_active' => 1]);
        $this->actingAs($admin, 'tenant-api')->withHeader('X-Tenant-ID', (string) $tenantId);
        $body = ['vendor_id' => $vendorId, 'currency_id' => $currencyId, 'cadence' => SettlementCadence::MONTHLY->value,
            'timezone' => 'Not/A/Timezone', 'closing_day' => 29];

        $url = '/api/tenant/v1/settlement-settings';
        $this->putJson($url, $body)->assertUnprocessable()->assertJsonValidationErrors(['timezone', 'closing_day']);
        $body['timezone'] = 'America/New_York';
        $body['closing_day'] = 28;
        $this->putJson($url, array_replace($body, ['currency_id' => $currencyId + 1000]))
            ->assertUnprocessable()->assertJsonValidationErrors(['currency_id']);
        $this->putJson($url, $body)->assertOk()->assertJsonPath('data.closing_day', 28);
    }

    private function createSchedule(string $startedAt): array
    {
        $tenant = Tenant::factory()->create();
        $vendor = Vendor::factory()->create();
        $currency = Currency::factory()->create();
        DB::table('tenant_vendors')->insert(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'status' => 2]);
        DB::table('tenant_vendor_settlement_settings')->insert([
            'tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'currency_id' => $currency->id,
            'cadence' => SettlementCadence::WEEKLY->value, 'timezone' => 'UTC', 'closing_day' => 1,
            'is_enabled' => 1, 'created_at' => $startedAt, 'updated_at' => $startedAt,
        ]);

        return [$tenant->id, $vendor->id, $currency->id];
    }
}
