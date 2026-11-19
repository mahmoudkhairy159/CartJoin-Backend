<?php

declare(strict_types=1);

namespace Modules\Reports\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Reports\App\Models\CommerceReportSnapshot;
use Modules\Reports\App\Models\OrderOperationsExport;
use Modules\Reports\App\Models\OrderOperationsGeneration;
use Tests\TestCase;

final class OrderOperationsSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_identity_cannot_create_another_attempt_budget_for_the_same_actor_and_day(): void
    {
        $attributes = ['scope_key' => 'platform', 'tenant_id' => null, 'vendor_id' => null, 'period_start' => '2026-11-01',
            'period_end' => '2026-11-03', 'as_of' => '2026-11-19 00:00:00', 'definition_version' => 1,
            'request_day' => '2026-11-19', 'expires_at' => now()->addDay(), 'actor_type' => 1, 'actor_id' => 17,
            'status' => 1, 'attempts' => 0, 'available_at' => now()];
        OrderOperationsExport::create($attributes + ['public_id' => (string) Str::uuid()]);
        $this->expectException(QueryException::class);
        OrderOperationsExport::create($attributes + ['public_id' => (string) Str::uuid()]);
    }

    public function test_generation_identity_is_unique_and_down_up_never_touches_existing_snapshots(): void
    {
        $snapshot = CommerceReportSnapshot::create(['tenant_id' => null, 'report_type' => 'revenue', 'period_granularity' => 'daily',
            'period_start' => '2026-11-01', 'period_end' => '2026-11-01', 'data' => ['retained_sentinel' => 'preserve'], 'generated_at' => now()]);
        $attributes = ['scope_key' => 'platform', 'tenant_id' => null, 'vendor_id' => null, 'period_start' => '2026-11-01',
            'period_end' => '2026-11-03', 'as_of' => '2026-11-19 00:00:00', 'definition_version' => 1,
            'actor_type' => 1, 'actor_id' => 17, 'status' => 1, 'attempts' => 0, 'available_at' => now()];
        OrderOperationsGeneration::create($attributes + ['public_id' => (string) Str::uuid()]);
        try {
            OrderOperationsGeneration::create($attributes + ['public_id' => (string) Str::uuid()]);
            self::fail('The same scope, period, definition and cutoff cannot create a second work budget.');
        } catch (QueryException) {
            self::assertSame(1, OrderOperationsGeneration::count());
        }
        $migration = require module_path('Reports', 'Database/migrations/2026_11_19_080300_create_order_operations_report_work.php');
        try {
            $migration->down();
            self::assertFalse(Schema::hasTable('order_operations_generations'));
            self::assertFalse(Schema::hasTable('order_operations_exports'));
            self::assertTrue(Schema::hasTable('cohort_report_generations'));
            self::assertSame(['retained_sentinel' => 'preserve'], $snapshot->fresh()->data);
        } finally {
            $migration->up();
        }
        self::assertTrue(Schema::hasTable('order_operations_generations'));
        self::assertTrue(Schema::hasTable('order_operations_exports'));
        self::assertSame(0, OrderOperationsGeneration::count());
        self::assertSame(['retained_sentinel' => 'preserve'], $snapshot->fresh()->data);
    }
}
