<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\ShippingProvider\App\Filters\ShippingProviderFilter;

class ShippingProvider extends Model
{
    // NOTE: ActiveScope hard-codes `is_active`, but this table uses `status`.
    // Deliberately does NOT use HasActiveScope; status filtering is manual.
    use Filterable,
        HasFactory;

    protected $table = 'shipping_providers';

    protected $fillable = [
        'code',
        'name',
        'status',
        'supports_labels',
        'supports_tracking',
    ];

    /**
     * status is an integer (tinyint, manual filtering — see class note).
     * supports_labels / supports_tracking are unsignedTinyInteger 0/1 flags
     * with NO boolean cast — the project's standing rule (flags read as plain
     * ints; resources already emit (int), filters coerce with (bool)).
     */
    protected $casts = [
        'status' => 'integer',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ShippingProviderFilter::class);
    }

    /**
     * Direct tenant activations of this provider.
     */
    public function tenantBindings(): HasMany
    {
        return $this->hasMany(TenantShippingProvider::class, 'provider_id');
    }

    /**
     * Rate quotes recorded against this provider across all tenants.
     */
    public function rateQuotes(): HasMany
    {
        return $this->hasMany(ProviderRateQuote::class, 'provider_id');
    }

    /**
     * Labels generated/stored against this provider across all tenants.
     */
    public function labels(): HasMany
    {
        return $this->hasMany(ShipmentLabel::class, 'provider_id');
    }
}
