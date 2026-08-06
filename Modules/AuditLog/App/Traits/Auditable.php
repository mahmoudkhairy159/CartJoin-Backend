<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Traits;

use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

trait Auditable
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logExcept(config('auditlog.redacted_fields', []))
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
