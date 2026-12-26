<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Loyalty\App\Jobs\ReconcileLoyaltyBalancesJob;
use Modules\Loyalty\Tests\CreatesLoyaltyFixtures;
use Tests\TestCase;

final class PlatformReconciliationScopeTest extends TestCase
{
    use CreatesLoyaltyFixtures, RefreshDatabase;

    private const URL = '/api/admin/v1/loyalty/reconciliation';

    public function test_malformed_or_conflicting_scope_cannot_launch_a_platform_run(): void
    {
        Queue::fake([ReconcileLoyaltyBalancesJob::class]);
        $this->postJson(self::URL, ['tenant_id' => -1])->assertUnauthorized();
        $this->signIn(false);
        $this->postJson(self::URL, ['tenant_id' => -1])->assertForbidden();
        $this->signIn(true);
        [$first] = $this->loyaltyFixture();
        [$second] = $this->loyaltyFixture();
        foreach ([
            ['tenantId' => -1], ['tenant_id' => 'abc'],
            ['tenant_id' => $first->id, 'tenantId' => $second->id],
            ['tenantId' => ''], ['tenant_id' => ' '], ['tenantId' => ' '], ['tenant_id' => ''],
        ] as $filters) {
            $this->postJson(self::URL, $filters)->assertUnprocessable()
                ->assertJsonPath('statusCode', 422)->assertJsonPath('success', false);
            $this->getJson(self::URL.'?'.http_build_query($filters))->assertUnprocessable();
        }
        foreach (['tenant_id', 'tenantId'] as $field) {
            $this->postJson(self::URL, [$field => null])->assertUnprocessable()->assertJsonValidationErrors($field);
        }

        Queue::assertNotPushed(ReconcileLoyaltyBalancesJob::class);
        $this->assertDatabaseCount('loyalty_reconciliation_runs', 0);
    }

    public function test_preview_and_queue_cover_the_same_tenant_for_both_filter_names(): void
    {
        Queue::fake([ReconcileLoyaltyBalancesJob::class]);
        $this->signIn(true);
        [$first] = $this->loyaltyFixture();
        [$second] = $this->loyaltyFixture();

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.tenants_checked', 2);
        foreach (['tenant_id' => $first, 'tenantId' => $second] as $field => $tenant) {
            $this->getJson(self::URL.'?'.$field.'='.$tenant->id)->assertOk()
                ->assertJsonPath('data.tenants_checked', 1)->assertJsonPath('data.results.0.tenant_id', $tenant->id)
                ->assertJsonPath('data.mismatches', null);
        }
        Queue::assertNotPushed(ReconcileLoyaltyBalancesJob::class);
        $this->assertDatabaseCount('loyalty_reconciliation_runs', 0);

        foreach (['tenant_id' => $first, 'tenantId' => $second] as $field => $tenant) {
            $this->postJson(self::URL, [$field => $tenant->id])->assertAccepted()
                ->assertJsonPath('data.tenants_queued', 1)->assertJsonPath('data.jobs.0.tenant_id', $tenant->id);
            Queue::assertPushed(ReconcileLoyaltyBalancesJob::class, fn ($job) => $job->tenantId === $tenant->id);
        }
        Queue::assertPushedTimes(ReconcileLoyaltyBalancesJob::class, 2);
        $this->postJson(self::URL)->assertAccepted()->assertJsonPath('data.tenants_queued', 2);
        Queue::assertPushedTimes(ReconcileLoyaltyBalancesJob::class, 4);
    }

    private function signIn(bool $allowed): void
    {
        $role = Role::create(['permission_type' => $allowed ? 'all' : 'custom', 'permissions' => $allowed ? null : []]);
        $this->actingAs(Admin::create([
            'name' => 'Loyalty reporting', 'username' => 'loyalty_'.$role->id,
            'email' => "loyalty-{$role->id}@example.test", 'phone' => '+20101234567'.(int) $allowed,
            'role_id' => $role->id, 'password' => 'Example-1!', 'is_active' => 1,
        ]), 'admin-api');
    }
}
