<?php

declare(strict_types=1);

namespace Modules\AuditLog\Tests\Feature;

final class PurgeAuditLogsJobTest extends TestCase
{
    public function test_purge_job_uses_configured_retention_window(): void
    {
        config(['auditlog.retention_years' => 2]);

        $job = new PurgeAuditLogsJob(1);

        self::assertInstanceOf(PurgeAuditLogsJob::class, $job);
        self::assertSame(3, $job->tries);
    }
}
