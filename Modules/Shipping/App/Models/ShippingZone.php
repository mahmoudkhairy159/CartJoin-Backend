<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Traits\HasActiveScope;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Shipping\App\Filters\ShippingZoneFilter;
use Modules\Tenant\App\Models\Tenant;

class ShippingZone extends Model implements TranslatableContract
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasActiveScope,
        HasFactory,
        Translatable;

    protected $table = 'shipping_zones';

    /**
     * Attributes handled by astrotomic/laravel-translatable via the
     * shipping_zone_translations table.
     */
    public $translatedAttributes = ['name'];

    protected $fillable = [
        'tenant_id',
        'name',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ShippingZoneFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function regions(): HasMany
    {
        return $this->hasMany(ShippingZoneRegion::class, 'shipping_zone_id');
    }

    public function methods(): HasMany
    {
        return $this->hasMany(ShippingMethod::class, 'shipping_zone_id');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(ShippingZoneTranslation::class, 'shipping_zone_id');
    }
}
