<?php

declare(strict_types=1);

namespace Modules\Refund\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tenant\App\Models\Tenant;

class RefundEvent extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    public $timestamps = false;

    protected $fillable = [
        'tenant_id',
        'refund_id',
        'event_type',
        'payload',
        'created_at',
    ];

    protected $casts = [
        'payload' => 'array',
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
}
