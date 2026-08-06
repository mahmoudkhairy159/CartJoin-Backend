<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\AuditLog\App\Jobs\PersistAuditLogJob;
use Spatie\Activitylog\ActivityLogger;
use Spatie\Activitylog\Contracts\Activity as ActivityContract;

final class QueuedActivityLogger extends ActivityLogger
{
    public function log(string $description): ?ActivityContract
    {
        if (! config('activitylog.queue.enabled', config('auditlog.queue.enabled', true))) {
            return parent::log($description);
        }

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

        if ($activity->subject instanceof Model && $activity->subject->getAttribute('tenant_id') !== null) {
            $activity->tenant_id = (int) $activity->subject->getAttribute('tenant_id');
        }

        $activity->properties = $this->redact($activity->properties);

        $pending = PersistAuditLogJob::dispatch(
            $activity->getAttributes(),
            $activity->getConnectionName(),
        );

        if (filled(config('activitylog.queue.connection'))) {
            $pending->onConnection((string) config('activitylog.queue.connection'));
        }
        if (filled(config('activitylog.queue.name'))) {
            $pending->onQueue((string) config('activitylog.queue.name'));
        }

        $this->activity = null;

        return null;
    }

    private function redact(mixed $value): mixed
    {
        if (is_array($value)) {
            return collect($value)
                ->reject(fn ($item, $key): bool => in_array((string) $key, config('auditlog.redacted_fields', []), true))
                ->map(fn ($item): mixed => $this->redact($item))
                ->all();
        }

        if ($value instanceof Collection) {
            return $this->redact($value->all());
        }

        return $value;
    }
}
