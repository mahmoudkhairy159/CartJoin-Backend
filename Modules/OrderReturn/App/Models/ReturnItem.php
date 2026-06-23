<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\OrderReturn\App\Filters\ReturnItemFilter;

class ReturnItem extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'return_items';

    protected $fillable = [
        'return_request_id',
        'order_item_id',
        'variant_id',
        'quantity_requested',
        'quantity_received',
        'condition',
        'restock',
    ];

    protected $casts = [
        'quantity_requested' => 'integer',
        'quantity_received' => 'integer',
        'restock' => 'boolean',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ReturnItemFilter::class);
    }

    public function returnRequest(): BelongsTo
    {
        return $this->belongsTo(ReturnRequest::class, 'return_request_id');
    }
}
