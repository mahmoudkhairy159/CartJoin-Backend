<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class BackfillReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_and_apply_reconcile_without_deleting_rows(): void
    {
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        Schema::table('loyalty_tiers', static fn (Blueprint $table) => $table->unsignedBigInteger('tenant_id')->nullable()->change());
        $programId = DB::table('loyalty_programs')->insertGetId([
            'tenant_id' => $tenant->id,
            'code' => 'BACKFILL-'.$tenant->id,
        ]);
        DB::table('loyalty_tiers')->insert([
            'loyalty_program_id' => $programId,
            'tenant_id' => null,
            'name' => 'Legacy',
            'code' => 'LEGACY',
        ]);

        $relativeReport = 'storage/app/tenancy-backfills/test-loyalty-tiers.json';
        $reportPath = base_path($relativeReport);

        try {
            $this->artisan('tenancy:backfill-tenant-id', [
                'target' => 'loyalty-tiers',
                '--dry-run' => true,
                '--report' => $relativeReport,
            ])->assertSuccessful();
            self::assertNull(DB::table('loyalty_tiers')->value('tenant_id'));

            $this->artisan('tenancy:backfill-tenant-id', [
                'target' => 'loyalty-tiers',
                '--apply' => true,
                '--report' => $relativeReport,
            ])->assertSuccessful();

            $report = json_decode((string) File::get($reportPath), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame(1, $report['before_total']);
            self::assertSame(1, $report['after_total']);
            self::assertSame(0, $report['deletions']);
            self::assertSame(0, $report['after_missing_tenant_id']);
            self::assertSame($tenant->id, DB::table('loyalty_tiers')->value('tenant_id'));
        } finally {
            File::delete($reportPath);
        }
    }
}
