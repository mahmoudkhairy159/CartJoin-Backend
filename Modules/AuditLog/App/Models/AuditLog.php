<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\AuditLog\App\Filters\AuditLogFilter;
use Modules\Tenant\App\Models\Tenant;

class AuditLog extends Model
{
    use Filterable,
        HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'audit_logs';

    protected $fillable = [
        'tenant_id',
        'auditable_type',
        'auditable_id',
        'event',
        'actor_type',
        'actor_id',
        'actor_name',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
        'url',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(AuditLogFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    public function actor(): MorphTo
    {
        return $this->morphTo();
    }
}
