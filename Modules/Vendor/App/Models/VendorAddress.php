<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\VendorAddressType;
use Modules\Vendor\App\Filters\VendorAddressFilter;

class VendorAddress extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'vendor_addresses';

    protected $fillable = [
        'vendor_id',
        'tenant_id',
        'type',
        'country_id',
        'state_id',
        'city_id',
        'line1',
        'line2',
        'postal_code',
        'phone',
    ];

    protected $casts = [
        'type' => VendorAddressType::class,
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(VendorAddressFilter::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
