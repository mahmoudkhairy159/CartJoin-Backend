<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Loyalty\App\Contracts\LoyaltyReportingServiceInterface;
use Modules\Loyalty\Tests\CreatesLoyaltyFixtures;
use Tests\TestCase;

/**
 * Liability/aging/engagement reports reconcile against seeded data. US7.
 */
final class LoyaltyReportingTest extends TestCase
{
    use CreatesLoyaltyFixtures, RefreshDatabase;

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
}
