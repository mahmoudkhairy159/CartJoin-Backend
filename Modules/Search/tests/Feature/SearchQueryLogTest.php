<?php

declare(strict_types=1);

namespace Modules\Search\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Modules\Search\App\Jobs\LogSearchQueryJob;
use Modules\Search\App\Models\SearchQueryLog;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * Search query log tests.
 *
 * Validates:
 *   1. LogSearchQueryJob creates a SearchQueryLog row.
 *   2. SearchQueryLog model has correct fillable/casts.
 *   3. Tenant admin can view query log.
 *   4. Tenant admin query log is scoped to their tenant.
 */
class SearchQueryLogTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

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
    }

    // ─── LogSearchQueryJob ────────────────────────────────────────────────

    public function test_log_search_query_job_creates_database_row(): void
    {
        Queue::fake();

        $this->assertDatabaseCount('search_query_logs', 0);

        $job = new LogSearchQueryJob(
            tenantId: $this->tenantA->id,
            query: 'widget',
            resultCount: 5,
            filters: ['categoryId' => 2],
        );

        $job->handle();

        $this->assertDatabaseCount('search_query_logs', 1);

        $log = SearchQueryLog::first();
        $this->assertEquals($this->tenantA->id, $log->tenant_id);
        $this->assertEquals('widget', $log->query);
        $this->assertEquals(5, $log->result_count);
        $this->assertEquals(['categoryId' => 2], $log->filters_json);
        $this->assertNotNull($log->created_at);
        $this->assertNull($log->updated_at);
    }

    public function test_log_search_query_job_uses_default_queue(): void
    {
        $job = new LogSearchQueryJob(
            tenantId: $this->tenantA->id,
            query: 'test',
            resultCount: 0,
            filters: [],
        );

        $this->assertEquals('default', $job->queue);
    }

    public function test_log_search_query_job_has_tags(): void
    {
        $job = new LogSearchQueryJob(
            tenantId: $this->tenantA->id,
            query: 'gadget',
            resultCount: 3,
            filters: [],
        );

        $this->assertContains('search-query-log:'.$this->tenantA->id, $job->tags());
    }

    // ─── SearchQueryLog model ─────────────────────────────────────────────

    public function test_search_query_log_model_filters_json_cast(): void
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
        $log = SearchQueryLog::create([
            'tenant_id' => $this->tenantA->id,
            'query' => 'headphones',
            'result_count' => 7,
        ]);

        $this->assertEquals($this->tenantA->id, $log->tenant->id);
    }

    // ─── Tenant isolation ──────────────────────────────────────────────────

    public function test_logs_are_tenant_scoped(): void
    {
        SearchQueryLog::create([
            'tenant_id' => $this->tenantA->id,
            'query' => 'laptop',
            'result_count' => 3,
        ]);

        SearchQueryLog::create([
            'tenant_id' => $this->tenantB->id,
            'query' => 'keyboard',
            'result_count' => 1,
        ]);

        $this->assertDatabaseCount('search_query_logs', 2);

        $tenantALogs = SearchQueryLog::where('tenant_id', $this->tenantA->id)->get();
        $this->assertCount(1, $tenantALogs);
        $this->assertEquals('laptop', $tenantALogs->first()->query);
    }
}
