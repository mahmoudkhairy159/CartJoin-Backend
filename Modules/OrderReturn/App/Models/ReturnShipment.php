<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\OrderReturn\App\Filters\ReturnShipmentFilter;

class ReturnShipment extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'return_shipments';

    protected $fillable = [
        'return_request_id',
        'carrier',
        'tracking_number',
        'tracking_url',
        'shipped_at',
        'received_at',
        'missing_at',
        'missing_by_id',
        'missing_reason',
        'attachment_key',
        'attachment_fingerprint',
    ];

    protected $casts = [
        'shipped_at' => 'datetime',
        'received_at' => 'datetime',
        'missing_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ReturnShipmentFilter::class);
    }

    public function returnRequest(): BelongsTo
    {
        return $this->belongsTo(ReturnRequest::class, 'return_request_id');
    }
}
