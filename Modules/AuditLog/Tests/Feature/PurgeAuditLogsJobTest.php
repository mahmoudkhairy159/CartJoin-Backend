<?php

declare(strict_types=1);

namespace Modules\AuditLog\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\AuditLog\App\Jobs\PurgeAuditLogsJob;
use Modules\AuditLog\App\Models\AuditLog;
use Modules\Tenant\App\Models\Tenant;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class PurgeAuditLogsJobTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith([true, true], 'platform logs')]
    #[TestWith([false, true], 'tenant logs')]
    #[TestWith([false, false], 'archiving disabled')]
    public function test_purge_only_removes_expired_rows_in_the_requested_scope(bool $central, bool $archive): void
    {
        $this->freezeTime();
        $disk = Storage::fake('audit-test');
        config([
            'auditlog.retention_years' => 1,
            'auditlog.archive.enabled' => $archive,
            'auditlog.archive.disk' => 'audit-test',
            'auditlog.archive.path' => 'audit-logs',
        ]);

        $tenantId = Tenant::factory()->createQuietly()->getKey();
        $otherId = Tenant::factory()->createQuietly()->getKey();
        $scope = $central ? null : $tenantId;
        $cutoff = now()->subYear();
        $expired = ['description' => 'expired', 'created_at' => $cutoff->copy()->subDay()];
        $target = AuditLog::query()->create(['tenant_id' => $scope] + $expired);
        $unrelated = AuditLog::query()->create(['tenant_id' => $central ? $tenantId : null] + $expired);
        $otherTenant = AuditLog::query()->create(['tenant_id' => $otherId] + $expired);
        $boundary = AuditLog::query()->create(['tenant_id' => $scope, 'description' => 'boundary', 'created_at' => $cutoff]);
        $fresh = AuditLog::query()->create(['tenant_id' => $scope, 'description' => 'recent']);

        $job = new PurgeAuditLogsJob($scope);
        $job->handle();

        self::assertSame(3, $job->tries);
        $this->assertModelMissing($target);
        $this->assertModelExists($unrelated);
        $this->assertModelExists($otherTenant);
        $this->assertModelExists($boundary);
        $this->assertModelExists($fresh);

        if (! $archive) {
            self::assertSame([], $disk->allFiles());

            return;
        }

        $path = 'audit-logs/'.now()->format('Y/m/d/').$target->id.'-'.$target->id.'.json';
        self::assertEqualsCanonicalizing([$path, $path.'.manifest'], $disk->allFiles());
        $rows = json_decode($disk->get($path), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([$target->id], array_column($rows, 'id'));
        self::assertSame($scope, $rows[0]['tenant_id']);
    }
}
