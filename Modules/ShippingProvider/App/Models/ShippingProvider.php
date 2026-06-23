<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\ShippingProvider\App\Filters\ShippingProviderFilter;

class ShippingProvider extends Model
{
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

    protected $casts = [
        'supports_labels' => 'boolean',
        'supports_tracking' => 'boolean',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ShippingProviderFilter::class);
    }
}
