<?php

declare(strict_types=1);

namespace Modules\Reports\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Reports\App\Contracts\CohortReportServiceInterface;
use Modules\Reports\App\Jobs\ReconcileCustomerCohortGenerations;
use Modules\Reports\App\Models\CohortReportExport;
use Modules\Reports\App\Models\CohortReportGeneration;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class CustomerCohortOwnerDeletionCleanupTest extends TestCase
{
    use RefreshDatabase;

    public static function removalCases(): array
    {
        return ['requesting account removed' => [false], 'owning tenant removed' => [true]];
    }

    #[DataProvider('removalCases')]
    public function test_removed_owner_cannot_read_but_global_reconciliation_still_expires_the_private_file(bool $removeTenant): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-19T10:00:00Z'));
        Queue::fake();
        Storage::fake('local');
        $tenant = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 1]);
        $actor = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $context = app(TenantContextInterface::class);
        $context->initialize($tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $service = app(CohortReportServiceInterface::class);
        $period = ['period' => 'monthly', 'from' => '2026-09-01', 'to' => '2026-11-30'];
        $service->generate($tenant->id, null, 'tenant-api', $actor->id, $period);
        $service->process(CohortReportGeneration::firstOrFail()->id);
        $id = $service->export($tenant->id, null, 'tenant-api', $actor->id, $period)['job_id'];
        $row = CohortReportExport::where('public_id', $id)->firstOrFail();
        $service->processExport($row->id);
        $row->refresh();
        $path = $row->path;
        self::assertIsString($path);
        self::assertFileExists($service->download($id, 'tenant-api', $actor->id));
        Storage::disk('local')->put('cohort-reports/unrelated-private.json', 'preserve');

        if ($removeTenant) {
            self::assertSame(1, DB::table('tenants')->where('id', $tenant->id)->delete());
        } else {
            self::assertSame(1, DB::table($actor->getTable())->where('id', $actor->id)->delete());
        }
        self::assertDatabaseHas('cohort_report_exports', ['id' => $row->id, 'path' => $path]);
        try {
            $service->download($id, 'tenant-api', $actor->id);
            self::fail('A removed owner retained private export access.');
        } catch (HttpExceptionInterface $exception) {
            self::assertSame(404, $exception->getStatusCode());
        }

        $context->end();
        self::assertNull($context->id());
        $maintenance = new ReconcileCustomerCohortGenerations;
        $maintenance->handle($service);
        Storage::disk('local')->assertExists($path);
        $this->travel(25)->hours();
        $maintenance->handle($service);
        Storage::disk('local')->assertMissing($path);
        self::assertNull($row->fresh()->path);
        Storage::disk('local')->assertExists('cohort-reports/unrelated-private.json');
    }
}
