<?php

declare(strict_types=1);

namespace Modules\Refund\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Tenant\App\Models\Tenant;

class RefundStatusHistory extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    public $timestamps = false;

    protected $table = 'refund_status_history';

    protected $fillable = [
        'refund_id',
        'tenant_id',
        'from_status',
        'to_status',
        'comment',
        'changed_by_type',
        'changed_by_id',
        'created_at',
    ];

    protected $casts = [
        'from_status' => RefundStatus::class,
        'to_status' => RefundStatus::class,
        'created_at' => 'datetime',
    ];

    public function refund(): BelongsTo
    {
        return $this->belongsTo(Refund::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function changedBy(): MorphTo
    {
        return $this->morphTo();
    }
}
