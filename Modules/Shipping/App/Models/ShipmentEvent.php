<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Tenant\App\Models\Tenant;

class ShipmentEvent extends Model
{
    use BelongsToCurrentTenant;
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'shipment_events';

    protected $fillable = [
        'shipment_id',
        'tenant_id',
        'status',
        'description',
        'location',
        'occurred_at',
        'is_verified',
        'is_test',
        'created_at',
    ];

    protected $casts = [
        'status' => ShipmentStatus::class,
        'occurred_at' => 'datetime',
        'is_verified' => 'boolean',
        'is_test' => 'boolean',
        'created_at' => 'datetime',
    ];

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class, 'shipment_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
