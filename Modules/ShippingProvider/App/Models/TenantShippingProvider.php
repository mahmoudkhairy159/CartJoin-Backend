<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Models;

use App\Traits\HasActiveScope;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\ShippingProvider\App\Filters\TenantShippingProviderFilter;
use Modules\Tenant\App\Models\Tenant;

class TenantShippingProvider extends Model
{
    use Filterable,
        HasActiveScope,
        HasFactory;

    protected $table = 'tenant_shipping_providers';

    protected $fillable = [
        'tenant_id',
        'provider_id',
        'credentials',
        'is_active',
        'status',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(TenantShippingProviderFilter::class);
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
