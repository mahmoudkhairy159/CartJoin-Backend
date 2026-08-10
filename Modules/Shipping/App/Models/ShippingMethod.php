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
use Modules\Shipping\App\Enums\ShippingMethodType;
use Modules\Shipping\App\Filters\ShippingMethodFilter;
use Modules\Tenant\App\Models\Tenant;

class ShippingMethod extends Model implements TranslatableContract
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasActiveScope,
        HasFactory,
        Translatable;

    protected $table = 'shipping_methods';

    /**
     * Attributes handled by astrotomic/laravel-translatable via the
     * shipping_method_translations table.
     */
    public $translatedAttributes = ['name', 'description'];

    protected $fillable = [
        'tenant_id',
        'shipping_zone_id',
        'name',
        'description',
        'type',
        'is_active',
        'sort_order',
        'estimated_days',
        'carrier',
    ];

    protected $casts = [
        'type' => ShippingMethodType::class,
        'sort_order' => 'integer',
        'estimated_days' => 'integer',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ShippingMethodFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function shippingZone(): BelongsTo
    {
        return $this->belongsTo(ShippingZone::class, 'shipping_zone_id');
    }

    public function rates(): HasMany
    {
        return $this->hasMany(ShippingRate::class, 'shipping_method_id');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(ShippingMethodTranslation::class, 'shipping_method_id');
    }
}
