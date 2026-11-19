<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Tests\Unit;

use Carbon\CarbonImmutable;
use Modules\SettlementPayout\App\DTOs\SettlementPeriod;
use Modules\SettlementPayout\App\Enums\SettlementCadence;
use Modules\SettlementPayout\App\Models\TenantVendorSettlementSetting;
use Modules\SettlementPayout\App\Services\SettlementPeriodResolver;
use Tests\TestCase;

/**
 * Backs spec US1/REQ-058-002 — cadence boundaries, closing-day validation,
 * DST-safe timezone handling, and manual cadence null-return.
 */
class SettlementPeriodResolverTest extends TestCase
{
    private SettlementPeriodResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resolver = new SettlementPeriodResolver;
    }

    public function test_manual_cadence_returns_null_due_period(): void
    {
        $setting = $this->makeSetting(SettlementCadence::MANUAL, closingDay: null);

        $this->assertNull($this->resolver->duePeriod($setting));
    }

    public function test_invalid_timezone_throws(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->resolver->assertValidTimezone('Not/A/Real/Zone');
    }

    public function test_weekly_requires_closing_day(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->resolver->assertValidClosingDay(SettlementCadence::WEEKLY, null);
    }

    public function test_monthly_closing_day_must_be_1_to_28(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->resolver->assertValidClosingDay(SettlementCadence::MONTHLY, 31);
    }

    public function test_weekly_closing_day_must_be_1_to_7(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->resolver->assertValidClosingDay(SettlementCadence::WEEKLY, 8);
    }

    public function test_monthly_day_28_is_valid(): void
    {
        $this->resolver->assertValidClosingDay(SettlementCadence::MONTHLY, 28);
        $this->expectNotToPerformAssertions();
    }

    public function test_weekly_due_period_is_half_open_and_non_empty(): void
    {
        $setting = $this->makeSetting(SettlementCadence::WEEKLY, closingDay: 1);

        $period = $this->resolver->duePeriod($setting);

        $this->assertInstanceOf(SettlementPeriod::class, $period);
        $this->assertNotSame($period->start, $period->end, 'half-open window must be non-empty');
        $this->assertTrue(strtotime($period->start) < strtotime($period->end));
    }

    public function test_biweekly_calendar_is_anchored_across_an_off_week_and_dst(): void
    {
        $setting = $this->makeSetting(SettlementCadence::BIWEEKLY, closingDay: 1);
        $setting->timezone = 'America/New_York';

        $this->travelTo(CarbonImmutable::parse('2026-03-16T04:00:00Z'));
        $period = $this->resolver->duePeriod($setting);
        $this->assertSame('2026-03-02T05:00:00+00:00', $period->start);
        $this->assertSame('2026-03-16T04:00:00+00:00', $period->end);

        $this->travelTo(CarbonImmutable::parse('2026-03-23T18:00:00Z'));
        $this->assertEquals($period, $this->resolver->duePeriod($setting));

        $this->travelTo(CarbonImmutable::parse('2026-03-30T04:00:00Z'));
        $this->assertSame($period->end, $this->resolver->duePeriod($setting)->start);
    }

    public function test_window_explicit_boundaries_are_utc(): void
    {
        $period = $this->resolver->window('UTC', '2026-01-01 00:00:00', '2026-01-15 00:00:00');

        $this->assertSame('2026-01-01', substr($period->start, 0, 10));
        $this->assertSame('2026-01-15', substr($period->end, 0, 10));
        $this->assertSame('UTC', $period->timezone);
    }

    private function makeSetting(SettlementCadence $cadence, ?int $closingDay): TenantVendorSettlementSetting
    {
        $setting = new TenantVendorSettlementSetting;
        $setting->timezone = 'UTC';
        $setting->cadence = $cadence;
        $setting->closing_day = $closingDay;

        return $setting;
    }
}
