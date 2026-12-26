<?php

declare(strict_types=1);

namespace Modules\Search\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Search\App\Jobs\LogSearchQueryJob;
use Modules\Search\App\Models\SearchQueryLog;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

/**
 * REQ-037-004 / REQ-037-005 — query logging and its tenant/admin surfaces.
 */
class SearchQueryLogTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private TenantAdmin $tenantAdminA;

    private Admin $platformAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'code' => 'LOG-TENANT-A',
            'email' => 'log-tenant-a@example.test',
            'phone' => '+6100000300',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'LOG-TENANT-B',
            'email' => 'log-tenant-b@example.test',
            'phone' => '+6100000301',
            'is_active' => 1,
        ]);

        $this->tenantAdminA = TenantAdmin::create([
            'tenant_id' => $this->tenantA->id,
            'role_id' => TenantRole::create([
                'tenant_id' => $this->tenantA->id,
                'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
            ])->id,
            'name' => 'Log Tenant A Admin',
            'username' => 'log_tenant_a',
            'email' => 'log.tenant.a@example.test',
            'phone' => '+6110000300',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        $this->platformAdmin = Admin::create([
            'name' => 'Log Platform Admin',
            'username' => 'log_platform_admin',
            'email' => 'log.platform@example.test',
            'phone' => '6120000300',
            'password' => 'Sup3rSecret!1',
            'role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id,
            'is_active' => 1,
        ]);
    }

    private function seedLog(Tenant $tenant, string $query, int $resultCount = 3): SearchQueryLog
    {
        return SearchQueryLog::create([
            'tenant_id' => $tenant->id,
            'query' => $query,
            'result_count' => $resultCount,
        ]);
    }

    /** @return array<int, string> */
    private function queries(TestResponse $response): array
    {
        return array_map(
            static fn (array $row): string => (string) $row['query'],
            $response->json('data.data') ?? []
        );
    }

    // ─── LogSearchQueryJob ────────────────────────────────────────────────

    public function test_log_search_query_job_creates_database_row(): void
    {
        $this->assertDatabaseCount('search_query_logs', 0);

        (new LogSearchQueryJob(
            tenantId: $this->tenantA->id,
            query: 'widget',
            resultCount: 5,
            filters: ['categoryId' => 2],
        ))->handle();

        $this->assertDatabaseCount('search_query_logs', 1);

        $log = SearchQueryLog::first();
        $this->assertEquals($this->tenantA->id, $log->tenant_id);
        $this->assertEquals('widget', $log->query);
        $this->assertEquals(5, $log->result_count);
        $this->assertEquals(['categoryId' => 2], $log->filters_json);
        $this->assertNotNull($log->created_at);
        $this->assertNull($log->updated_at);
    }

    public function test_zero_result_queries_are_logged_with_zero_count(): void
    {
        (new LogSearchQueryJob(
            tenantId: $this->tenantA->id,
            query: 'nothing matches this',
            resultCount: 0,
        ))->handle();

        $this->assertDatabaseHas('search_query_logs', [
            'tenant_id' => $this->tenantA->id,
            'query' => 'nothing matches this',
            'result_count' => 0,
        ]);
    }

    public function test_log_search_query_job_targets_the_default_queue(): void
    {
        $job = new LogSearchQueryJob(
            tenantId: $this->tenantA->id,
            query: 'test',
            resultCount: 0,
        );

        $this->assertSame('default', $job->queue);
    }

    public function test_log_search_query_job_has_tenant_scoped_tags(): void
    {
        $job = new LogSearchQueryJob(
            tenantId: $this->tenantA->id,
            query: 'gadget',
            resultCount: 3,
        );

        $this->assertContains('search-query-log:'.$this->tenantA->id, $job->tags());
    }

    // ─── SearchQueryLog model ─────────────────────────────────────────────

    public function test_search_query_log_casts_filters_json_to_array(): void
    {
        $log = SearchQueryLog::create([
            'tenant_id' => $this->tenantA->id,
            'query' => 'phone case',
            'result_count' => 12,
            'filters_json' => ['brandId' => 5, 'inStock' => true],
        ]);

        $this->assertIsArray($log->filters_json);
        $this->assertEquals(5, $log->filters_json['brandId']);
        $this->assertTrue($log->filters_json['inStock']);
    }

    public function test_search_query_log_belongs_to_tenant(): void
    {
        $log = $this->seedLog($this->tenantA, 'headphones', 7);

        $this->assertEquals($this->tenantA->id, $log->tenant->id);
    }

    // ─── Tenant surface (REQ-037-005) ─────────────────────────────────────

    public function test_query_log_filters_keep_tenant_scope_before_validation_and_include_end_day(): void
    {
        $url = '/api/tenant/v1/search/query-log';
        $this->getJson($url.'?page=0')->assertUnauthorized();
        $this->seedLog($this->tenantA, 'end day', 0)->forceFill(['created_at' => '2025-06-12 23:59:59'])->save();
        $this->seedLog($this->tenantA, 'following day', 0)->forceFill(['created_at' => '2025-06-13 00:00:00'])->save();
        $this->seedLog($this->tenantA, 'with results')->forceFill(['created_at' => '2025-06-12 16:00:00'])->save();
        $this->seedLog($this->tenantB, 'foreign', 0)->forceFill(['created_at' => '2025-06-12 19:00:00'])->save();
        $this->actingAs($this->tenantAdminA, 'tenant-api');
        $this->getJson($url.'?tenant_id='.$this->tenantB->id.'&page=0')->assertNotFound();
        $this->getJson($url.'?tenantId='.$this->tenantA->id.'&tenant_id='.$this->tenantB->id)->assertNotFound();
        $this->getJson($url.'?page=0&zeroResultsOnly=unknown&per_page[]=1&search[]=abc')
            ->assertUnprocessable()->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['page', 'zeroResultsOnly', 'per_page', 'search']);
        $this->getJson($url.'?dateRange[]=2025-06-13&dateRange[]=2025-06-12')
            ->assertUnprocessable()->assertJsonValidationErrors('dateRange.1');
        $result = $this->getJson($url.'?date_range[]=2025-06-12&date_range[]=2025-06-12&zero_results_only=yes&perPage=3')
            ->assertOk()->assertJsonPath('data.pagination.per_page', 3);
        $this->assertSame(['end day'], $this->queries($result));
    }

    public function test_admin_log_validates_scope_and_normalizes_false_without_narrowing_results(): void
    {
        $this->seedLog($this->tenantA, 'first');
        $this->seedLog($this->tenantB, 'selected');
        $url = '/api/admin/v1/search/query-log';
        $this->actingAs($this->platformAdmin, 'admin-api');
        $this->getJson($url.'?tenantId[]=1&date_range=oops&zero_results_only[]=1')->assertUnprocessable()
            ->assertJsonValidationErrors(['tenantId', 'dateRange', 'zeroResultsOnly']);
        foreach (['tenantId=&tenant_id='.$this->tenantB->id, 'tenant_id=&tenantId='.$this->tenantB->id, 'tenantId='.$this->tenantA->id.'&tenant_id='.$this->tenantB->id] as $query) {
            $this->getJson($url.'?'.$query)->assertUnprocessable()->assertJsonValidationErrors('tenantId');
        }
        $this->assertCount(2, $this->queries($this->getJson($url.'?tenantId=')->assertOk()));
        $this->assertCount(2, $this->queries($this->getJson($url.'?tenant_id=')->assertOk()));
        $response = $this->getJson($url.'?tenant_id='.$this->tenantB->id.'&zeroResultsOnly=false&perPage=101')
            ->assertOk()->assertJsonPath('data.pagination.per_page', 100);
        $this->assertSame(['selected'], $this->queries($response));
    }

    public function test_tenant_admin_sees_only_their_own_logs(): void
    {
        $this->seedLog($this->tenantA, 'laptop');
        $this->seedLog($this->tenantB, 'keyboard');

        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/search/query-log');

        $response->assertOk();

        $queries = $this->queries($response);
        $this->assertContains('laptop', $queries);
        $this->assertNotContains('keyboard', $queries);
    }

    public function test_tenant_admin_naming_another_tenant_gets_404(): void
    {
        $this->seedLog($this->tenantB, 'keyboard');

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/search/query-log?tenantId='.$this->tenantB->id)
            ->assertNotFound();
    }

    public function test_tenant_admin_naming_their_own_tenant_is_allowed(): void
    {
        $this->seedLog($this->tenantA, 'laptop');

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/search/query-log?tenantId='.$this->tenantA->id)
            ->assertOk();
    }

    public function test_tenant_query_log_requires_authentication(): void
    {
        $this->getJson('/api/tenant/v1/search/query-log')->assertUnauthorized();
    }

    public function test_tenant_admin_can_filter_zero_result_queries(): void
    {
        $this->seedLog($this->tenantA, 'has results', 4);
        $this->seedLog($this->tenantA, 'no results', 0);

        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/search/query-log?zeroResultsOnly=1');

        $response->assertOk();
        $this->assertSame(['no results'], $this->queries($response));
    }

    // ─── Admin surface (REQ-037-005) ──────────────────────────────────────

    public function test_platform_admin_sees_all_tenants_logs(): void
    {
        $this->seedLog($this->tenantA, 'laptop');
        $this->seedLog($this->tenantB, 'keyboard');

        $response = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/search/query-log');

        $response->assertOk();

        $queries = $this->queries($response);
        $this->assertContains('laptop', $queries);
        $this->assertContains('keyboard', $queries);
    }

    public function test_platform_admin_can_filter_by_tenant(): void
    {
        $this->seedLog($this->tenantA, 'laptop');
        $this->seedLog($this->tenantB, 'keyboard');

        $response = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/search/query-log?tenantId='.$this->tenantB->id);

        $response->assertOk();
        $this->assertSame(['keyboard'], $this->queries($response));
    }

    public function test_admin_query_log_requires_authentication(): void
    {
        $this->getJson('/api/admin/v1/search/query-log')->assertUnauthorized();
    }
}
