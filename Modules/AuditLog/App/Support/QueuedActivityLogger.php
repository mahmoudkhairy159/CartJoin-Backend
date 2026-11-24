<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\AuditLog\App\Jobs\PersistAuditLogJob;
use Spatie\Activitylog\ActivityLogger;
use Spatie\Activitylog\Contracts\Activity as ActivityContract;
use Modules\Tenant\App\Models\Tenant;

final class QueuedActivityLogger extends ActivityLogger
{
    public function log(string $description): ?ActivityContract
    {
        if ($this->logStatus->disabled()) {
            return null;
        }

        $activity = $this->getActivity();
        if (! $activity instanceof Model) {
            return parent::log($description);
        }

        $activity->description = $this->replacePlaceholders(
            $activity->description ?? $description,
            $activity
        );

        if (isset($activity->subject) && method_exists($activity->subject, 'tapActivity')) {
            $this->tap([$activity->subject, 'tapActivity'], $activity->event ?? '');
        }

        if ($activity->subject instanceof Tenant) {
            $activity->tenant_id = (int) $activity->subject->getKey();
        } elseif ($activity->subject instanceof Model && $activity->subject->getAttribute('tenant_id') !== null) {
            $activity->tenant_id = (int) $activity->subject->getAttribute('tenant_id');
        }

        $activity->properties = AuditProperties::sanitize($activity->properties);
        $activity->event_id = (string) Str::uuid();
        $activity->occurred_at = now();
        $activity->original_tenant_id = $activity->tenant_id;

        if (! config('activitylog.queue.enabled', config('auditlog.queue.enabled', true))) {
            $activity->save();
            $this->activity = null;

            return $activity;
        }

        $attributes = $activity->getAttributes();
        $attributes['properties'] = $activity->properties?->all();
        $attributes['created_at'] ??= now()->toDateTimeString();

        $pending = PersistAuditLogJob::dispatch($attributes, $activity->getConnectionName())->afterCommit();

        if (filled(config('activitylog.queue.connection'))) {
            $pending->onConnection((string) config('activitylog.queue.connection'));
        }
        if (filled(config('activitylog.queue.name'))) {
            $pending->onQueue((string) config('activitylog.queue.name'));
        }

        $this->activity = null;

        return null;
    }
}
