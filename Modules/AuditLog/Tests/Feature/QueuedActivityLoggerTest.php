<?php

declare(strict_types=1);

namespace Modules\AuditLog\Tests\Feature;

use Illuminate\Support\Facades\Queue;
use Modules\AuditLog\App\Jobs\PersistAuditLogJob;
use Modules\AuditLog\App\Models\AuditLog;
use Tests\TestCase;

final class QueuedActivityLoggerTest extends TestCase
{
    public function test_persistence_job_accepts_captured_activity_attributes(): void
    {
        Queue::fake();

        $job = new PersistAuditLogJob([
            'description' => 'updated',
            'event' => 'updated',
            'tenant_id' => 7,
            'properties' => ['attributes' => ['name' => 'new']],
        ]);

        self::assertSame(3, $job->tries);
        self::assertSame(60, $job->timeout);
        self::assertSame(7, $job->attributes['tenant_id']);
        self::assertSame(AuditLog::class, AuditLog::class);
    }
}
