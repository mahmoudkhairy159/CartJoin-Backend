<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\ShippingProvider\App\Filters\ProviderRateQuoteFilter;
use Modules\Tenant\App\Models\Tenant;

class ProviderRateQuote extends Model
{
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

    public function modelFilter(): string
    {
        return $this->provideFilter(ProviderRateQuoteFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ShippingProvider::class, 'provider_id');
    }
}
