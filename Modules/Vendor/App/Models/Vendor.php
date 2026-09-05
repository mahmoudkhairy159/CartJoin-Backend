<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Models;

use App\Traits\UploadFileTrait;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Order\App\Models\Order;
use Modules\Vendor\App\Filters\VendorFilter;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;

class Vendor extends Model implements TranslatableContract
{
    use Filterable,
        HasFactory,
        Translatable,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'vendors';

    protected $table = 'vendors';

    public $translatedAttributes = [
        'name',
        'description',
    ];

    protected $appends = ['logo_url'];

    protected $fillable = [
        'slug',
        'email',
        'phone',
        'logo',
        'website',
        'is_active',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(VendorFilter::class);
    }

    protected function getLogoUrlAttribute()
    {
        return $this->logo ? $this->getFileUrl($this->logo) : null;
    }

    public function translations(): HasMany
    {
        return $this->hasMany(VendorTranslation::class, 'vendor_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(VendorDocument::class, 'vendor_id');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(VendorAddress::class, 'vendor_id');
    }

    public function vendorAdmins(): HasMany
    {
        return $this->hasMany(VendorAdmin::class, 'vendor_id');
    }

    public function vendorRoles(): HasMany
    {
        return $this->hasMany(VendorRole::class, 'vendor_id');
    }

    public function vendorPayoutAccounts(): HasMany
    {
        return $this->hasMany(VendorPayoutAccount::class, 'vendor_id');
    }

    public function tenantVendors(): HasMany
    {
        return $this->hasMany(TenantVendor::class, 'vendor_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'vendor_id');
    }
}
