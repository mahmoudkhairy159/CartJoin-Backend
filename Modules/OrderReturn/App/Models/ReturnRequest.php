<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\OrderReturn\App\Filters\ReturnRequestFilter;
use Modules\Tenant\App\Models\Tenant;

class ReturnRequest extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'return_requests';

    protected $fillable = [
        'tenant_id',
        'order_id',
        'user_id',
        'return_number',
        'status',
        'reason',
        'notes',
        'refund_method',
        'approved_by_id',
        'exchange_order_id',
        'received_at',
        'restocked_at',
    ];

    protected $casts = [
        'received_at' => 'datetime',
        'restocked_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ReturnRequestFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReturnItem::class, 'return_request_id');
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(ReturnShipment::class, 'return_request_id');
    }
}
