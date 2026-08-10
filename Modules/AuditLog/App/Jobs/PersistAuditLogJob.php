<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\AuditLog\App\Models\AuditLog;
use Throwable;

final class PersistAuditLogJob implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(
        public array $attributes,
        public ?string $connectionName = null,
    ) {}

    public function handle(): void
    {
        $activity = new AuditLog;
        if ($this->connectionName !== null) {
            $activity->setConnection($this->connectionName);
        }

        $activity->forceFill($this->attributes)->save();
    }

    public function failed(?Throwable $exception): void
    {
        if ($exception !== null) {
            report($exception);
        }
    }
}
