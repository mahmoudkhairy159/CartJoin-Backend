<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Enums\VendorAdminAddressType;
use Modules\VendorAdmin\App\Filters\VendorAdminAddressFilter;

class VendorAdminAddress extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'vendor_admin_addresses';

    protected $fillable = [
        'vendor_id',
        'admin_id',
        'type',
        'label',
        'phone',
        'address',
        'latitude',
        'longitude',
        'city_id',
        'state_id',
        'country_id',
        'postal_code',
    ];

    protected $casts = [
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'type' => VendorAdminAddressType::class,
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(VendorAdminAddressFilter::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(VendorAdmin::class, 'admin_id');
    }
}
