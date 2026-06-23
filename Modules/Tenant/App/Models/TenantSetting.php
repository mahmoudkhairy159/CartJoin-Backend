<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Models;

use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tenant\App\Filters\TenantSettingFilter;

class TenantSetting extends Model
{
    use Filterable,
        HasFactory,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'tenant_settings';

    protected $table = 'tenant_settings';

    protected $fillable = [
        'tenant_id',
        'currency_id',
        'timezone',
        'tax_mode',
        'tax_percentage',
        'payment_gateway',
        'shipping_origin_country_id',
        'shipping_origin_city_id',
        'logo',
        'favicon',
        'allow_guest_checkout',
        'marketplace_mode',
        'vendor_marketplace_enabled',
        'low_stock_threshold',
        'return_window_days',
        'vendor_product_auto_publish',
    ];

    protected $casts = [
        'tax_percentage' => 'decimal:2',
        'allow_guest_checkout' => 'boolean',
        'vendor_marketplace_enabled' => 'boolean',
        'low_stock_threshold' => 'integer',
        'return_window_days' => 'integer',
        'vendor_product_auto_publish' => 'boolean',
    ];

    protected $appends = [
        'logo_url',
        'favicon_url',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(TenantSettingFilter::class);
    }

    protected function getLogoUrlAttribute()
    {
        return $this->logo ? $this->getFileUrl($this->logo) : null;
    }

    protected function getFaviconUrlAttribute()
    {
        return $this->favicon ? $this->getFileUrl($this->favicon) : null;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
