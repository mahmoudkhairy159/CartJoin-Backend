<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Currency\App\Models\Currency;
use Modules\Shipping\App\Models\Shipment;
use Modules\ShippingProvider\App\Filters\ProviderRateQuoteFilter;
use Modules\Tenant\App\Models\Tenant;

class ProviderRateQuote extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;

    protected $table = 'provider_rate_quotes';

    protected $fillable = [
        'tenant_id',
        'provider_id',
        'shipment_id',
        'amount',
        'currency_id',
        'expires_at',
        'metadata',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'expires_at' => 'datetime',
        'metadata' => 'array',
    ];

    protected $appends = [
        'is_expired',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ProviderRateQuoteFilter::class);
    }

    /**
     * Quotes that have not expired (or have no expiry).
     */
    public function scopeUnexpired(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
        });
    }

    public function getIsExpiredAttribute(): bool
    {
        return $this->expires_at !== null
            && $this->expires_at->lessThanOrEqualTo(now());
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ShippingProvider::class, 'provider_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_id');
    }

    /**
     * Read-only display reference — the admin provider screen renders the
     * quoted shipment's order number instead of a bare `shipment_id`
     * (ShipmentLabel carries the same relation).
     */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class, 'shipment_id');
    }
}
