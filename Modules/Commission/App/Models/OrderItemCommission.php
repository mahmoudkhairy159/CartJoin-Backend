<?php

declare(strict_types=1);

namespace Modules\Commission\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Commission\App\Filters\OrderItemCommissionFilter;
use Modules\Tenant\App\Models\Tenant;

class OrderItemCommission extends Model
{
    use Filterable,
        HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'order_item_commissions';

    protected $fillable = [
        'tenant_id',
        'order_id',
        'order_item_id',
        'vendor_id',
        'gross_amount',
        'commission_amount',
        'commission_percentage',
    ];

    protected $casts = [
        'gross_amount' => 'decimal:2',
        'commission_amount' => 'decimal:2',
        'commission_percentage' => 'decimal:2',
        'created_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(OrderItemCommissionFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
