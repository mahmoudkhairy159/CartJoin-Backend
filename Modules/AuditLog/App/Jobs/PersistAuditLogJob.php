<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\AuditLog\App\Models\AuditLog;
use Modules\Tenant\App\Models\Tenant;
use Throwable;

final class PersistAuditLogJob implements RunsWithoutTenancy, ShouldBeEncrypted, ShouldQueue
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

        $attributes = $this->attributes;
        // Older pending jobs contain JSON from the model's raw attributes.
        if (is_string($attributes['properties'] ?? null)) {
            $attributes['properties'] = json_decode($attributes['properties'], true, flags: JSON_THROW_ON_ERROR);
        }

        if (isset($attributes['tenant_id']) && ! Tenant::withoutActiveScope()->whereKey($attributes['tenant_id'])->exists()) {
            $attributes['original_tenant_id'] ??= $attributes['tenant_id'];
            $attributes['tenant_id'] = null;
        }

        if (isset($attributes['event_id'])) {
            $activity->newQuery()->firstOrCreate(['event_id' => $attributes['event_id']], $attributes);

            return;
        }

        $activity->forceFill($attributes)->save();
    }

    public function failed(?Throwable $exception): void
    {
        if ($exception !== null) {
            report($exception);
        }
    }
}
