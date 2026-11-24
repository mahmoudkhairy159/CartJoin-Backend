<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Models;

use EloquentFilter\Filterable;
use Modules\AuditLog\App\Filters\AuditLogFilter;
use Spatie\Activitylog\Models\Activity as SpatieActivity;

class AuditLog extends SpatieActivity
{
    use Filterable;

    protected $table = 'audit_logs';

    public $guarded = [];

    protected $casts = [
        'properties' => 'collection',
        'occurred_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(AuditLogFilter::class);
    }
}
