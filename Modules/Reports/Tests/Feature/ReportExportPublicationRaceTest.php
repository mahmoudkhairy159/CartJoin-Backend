<?php

declare(strict_types=1);

namespace Modules\Reports\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Modules\Reports\App\Contracts\ReportServiceInterface;
use Modules\Reports\App\Enums\CohortWorkStatus;
use Modules\Reports\App\Jobs\ExportTenantReportJob;
use Modules\Reports\App\Models\ReportExportFile;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use RuntimeException;
use Tests\TestCase;

final class ReportExportPublicationRaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_attempts_write_distinct_temporary_files(): void
    {
        [$service, $row, $job] = $this->queuedExport();
        $queuedPayload = serialize($job);
        $disk = Storage::disk('local');
        $writes = [];
        $proxy = Mockery::mock($disk);
        $proxy->shouldReceive('put')->andReturnUsing(function ($path, $contents, $options = []) use ($disk, &$writes) {
            $writes[] = $path;

            return $disk->put($path, $contents, $options);
        });
        Storage::shouldReceive('disk')->with('local')->andReturn($proxy);

        $job->handle($service);
        self::assertSame(CohortWorkStatus::READY->value, (int) $row->fresh()->status);
        // Simulate a recovered run. The original serialized job has no mutated
        // execution properties, as is true for a broker redelivery.
        $row->fresh()->forceFill(['status' => CohortWorkStatus::QUEUED->value])->save();
        unserialize($queuedPayload)->handle($service);

        self::assertCount(2, $writes);
        self::assertNotSame($writes[0], $writes[1], 'Separate attempts must never overwrite or delete one shared staging file.');
        self::assertSame(2, (int) $row->fresh()->attempts);
        Storage::disk('local')->assertExists('reports/'.$row->public_id.'.json');
    }

    public function test_a_result_is_not_ready_before_its_private_file_is_published(): void
    {
        [$service, $row, $job] = $this->queuedExport();
        $disk = Storage::disk('local');
        $readyDuringMove = false;
        $moved = false;
        $proxy = Mockery::mock($disk);
        $proxy->shouldReceive('move')->andReturnUsing(function ($from, $to) use ($disk, $row, &$readyDuringMove, &$moved) {
            $moved = true;
            $readyDuringMove = (int) $row->fresh()->status === CohortWorkStatus::READY->value;

            return $disk->move($from, $to);
        });
        Storage::shouldReceive('disk')->with('local')->andReturn($proxy);

        $job->handle($service);

        self::assertTrue($moved);
        self::assertFalse($readyDuringMove, 'Readers must not see ready while the artifact still has no published file.');
        self::assertSame(CohortWorkStatus::READY->value, (int) $row->fresh()->status);
        Storage::disk('local')->assertExists('reports/'.$row->public_id.'.json');
    }

    public function test_a_fresh_failed_callback_does_not_lose_the_durable_failure(): void
    {
        [$service, $row, $job] = $this->queuedExport();
        $queuedPayload = serialize($job);
        $disk = Storage::disk('local');
        $proxy = Mockery::mock($disk);
        $proxy->shouldReceive('put')->andThrow(new RuntimeException('test_private_storage_unavailable'));
        Storage::shouldReceive('disk')->with('local')->andReturn($proxy);

        try {
            $job->handle($service);
            self::fail('A failed private write must propagate.');
        } catch (RuntimeException $error) {
            // Laravel resolves failed() from the original queued payload;
            // runtime claim properties are not available on that instance.
            unserialize($queuedPayload)->failed($error);
        }

        self::assertSame(CohortWorkStatus::FAILED->value, (int) $row->fresh()->status);
        self::assertNull($row->fresh()->path);
        Storage::disk('local')->assertMissing('reports/'.$row->public_id.'.json');
    }

    public function test_a_false_storage_write_is_a_durable_failure(): void
    {
        $this->assertFalseStorageOperationFails('put');
    }

    public function test_a_false_storage_move_is_a_durable_failure(): void
    {
        $this->assertFalseStorageOperationFails('move');
    }

    private function assertFalseStorageOperationFails(string $operation): void
    {
        [$service, $row, $job] = $this->queuedExport();
        $disk = Storage::disk('local');
        $proxy = Mockery::mock($disk);
        $proxy->shouldReceive($operation)->andReturn(false);
        Storage::shouldReceive('disk')->with('local')->andReturn($proxy);

        try {
            $job->handle($service);
            self::fail('Storage failure must propagate to the queue worker.');
        } catch (RuntimeException $error) {
            self::assertStringContainsString('Private report', $error->getMessage());
        }

        self::assertSame(CohortWorkStatus::FAILED->value, (int) $row->fresh()->status);
        self::assertNull($row->fresh()->path);
        Storage::disk('local')->assertMissing('reports/'.$row->public_id.'.json');
    }

    /** @return array{ReportServiceInterface, ReportExportFile, ExportTenantReportJob} */
    private function queuedExport(): array
    {
        Storage::fake('local');
        $tenant = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 1]);
        $actor = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $this->actingAs($actor, 'tenant-api')->withHeader('X-Tenant-ID', (string) $tenant->id);
        $service = app(ReportServiceInterface::class);
        $service->generateSnapshot('orders', (int) $tenant->id, null, 'daily', '2026-11-18', '2026-11-18');
        Queue::fake([ExportTenantReportJob::class]);
        $id = $this->postJson('/api/tenant/v1/reports/orders/export', [
            'period' => 'daily', 'from' => '2026-11-18', 'to' => '2026-11-18',
        ])->assertOk()->json('data.job_id');

        return [$service, ReportExportFile::where('public_id', $id)->firstOrFail(), Queue::pushed(ExportTenantReportJob::class)->first()];
    }
}
