<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\Loyalty\App\Contracts\LoyaltyReportingServiceInterface;
use Modules\Loyalty\App\Models\LoyaltyPointLot;
use Modules\Loyalty\Tests\CreatesLoyaltyFixtures;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Liability/aging/engagement reports reconcile against seeded data. US7.
 */
final class LoyaltyReportingTest extends TestCase
{
    use CreatesLoyaltyFixtures, RefreshDatabase;

    public function test_tenant_account_filters_accept_known_keys_and_reject_malformed_values(): void
    {
        [$tenant] = $this->loyaltyFixture();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $this->actingAs(TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]), 'tenant-api');
        $url = '/api/tenant/v1/loyalty/accounts';
        $this->getJson($url.'?status=1&tierId=1')->assertOk();
        $this->getJson($url.'?status[]=1&tierId[]=2&per_page[]=10')->assertUnprocessable()
            ->assertJsonValidationErrors(['status', 'tierId', 'per_page']);
    }

    public static function staffLists(): array
    {
        return [
            ['tenant', 'accounts', 1, 1, 1],
            ['tenant', 'adjustments', 20, 20, null],
            ['admin', 'risk-alerts', 101, 100, null],
        ];
    }

    #[DataProvider('staffLists')]
    public function test_staff_pagination_reports_the_actual_page_size_and_range(
        string $surface, string $list, int $requested, int $perPage, ?int $position
    ): void {
        if ($surface === 'admin') {
            $this->actingAs(Admin::factory()->superAdmin()->create(), 'admin-api');
        } else {
            [$tenant] = $this->loyaltyFixture();
            $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
            $this->actingAs(TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]), 'tenant-api');
        }

        $this->getJson("/api/$surface/v1/loyalty/$list?per_page=$requested")
            ->assertOk()->assertJsonPath('data.pagination.per_page', $perPage)
            ->assertJsonPath('data.pagination.from', $position)->assertJsonPath('data.pagination.to', $position);
    }

    public function test_liability_sums_outstanding_points(): void
    {
        [$tenant, , , , , $account] = $this->loyaltyFixture(accountBalance: 500);

        $service = app(LoyaltyReportingServiceInterface::class);
        $result = $service->liability($tenant->id);

        $this->assertSame(500, $result['outstanding_points']);
        $this->assertSame(0, $result['reserved_points']);
    }

    public function test_platform_liability_is_paged_and_summary_covers_the_workspace_scope(): void
    {
        [$first] = $this->loyaltyFixture(accountBalance: 500);
        [$second] = $this->loyaltyFixture(accountBalance: 200);
        $service = app(LoyaltyReportingServiceInterface::class);

        $overview = $service->platformOverview(perPage: 1);
        $this->assertSame(2, $overview['pagination']['total']);
        $this->assertSame(2, $overview['pagination']['last_page']);
        $this->assertCount(1, $overview['tenants']);
        $this->assertSame($first->id, $overview['tenants']->first()['tenant_id']);
        $this->assertSame(700, $overview['summary']['outstanding_points']);

        $scoped = $service->platformOverview(['tenantId' => $second->id], perPage: 1);
        $this->assertSame(1, $scoped['pagination']['total']);
        $this->assertSame(200, $scoped['summary']['available_points']);
    }

    public function test_engagement_counts_accounts_and_volume(): void
    {
        [$tenant] = $this->loyaltyFixture();
        $service = app(LoyaltyReportingServiceInterface::class);
        $result = $service->engagement($tenant->id);

        $this->assertGreaterThanOrEqual(1, $result['active_accounts']);
    }

    public function test_aging_counts_only_unreserved_points_at_each_inclusive_cutoff_in_one_query(): void
    {
        $this->freezeTime();
        [$tenant] = $this->loyaltyFixture(accountBalance: 120);
        [$other] = $this->loyaltyFixture(accountBalance: 900);
        LoyaltyPointLot::where('tenant_id', $other->id)->update(['expires_at' => now()->addDay()]);
        $lot = LoyaltyPointLot::where('tenant_id', $tenant->id)->sole();
        $report = app(LoyaltyReportingServiceInterface::class);
        foreach ([7 => [90, 90, 90, 90], 31 => [0, 0, 90, 90], 91 => [0, 0, 0, 0]] as $days => $expected) {
            $lot->update(['reserved_points' => 30, 'expires_at' => now()->addDays($days)]);
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $buckets = $report->aging($tenant->id)['buckets'];
                self::assertSame([7, 30, 60, 90], array_column($buckets, 'days'));
                self::assertSame($expected, array_column($buckets, 'points'));
                self::assertCount(1, DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        }
    }
}
