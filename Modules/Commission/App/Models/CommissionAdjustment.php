<?php

declare(strict_types=1);

namespace Modules\Commission\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Commission\App\Filters\CommissionAdjustmentFilter;
use Modules\Tenant\App\Models\Tenant;

class CommissionAdjustment extends Model
{
    use Filterable,
        HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'commission_adjustments';

    protected $fillable = [
        'tenant_id',
        'vendor_id',
        'amount',
        'reason',
        'actor_id',
        'actor_type',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'created_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(CommissionAdjustmentFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function actor(): MorphTo
    {
        return $this->morphTo();
    }
}
