<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tenant\App\Casts\MarketplaceModeCast;
use Modules\Tenant\App\Casts\TaxModeCast;
use Modules\Tenant\App\Filters\TenantSettingFilter;

class TenantSetting extends Model
{
    use BelongsToCurrentTenant;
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
        'review_auto_approve',
        'seo_google_analytics_id',
        'seo_google_tag_manager_id',
        'seo_facebook_pixel_id',
        'seo_robots_custom',
        'seo_noindex_out_of_stock',
        'seo_sitemap_change_frequency',
    ];

    protected $casts = [
        'tax_mode' => TaxModeCast::class,
        'tax_percentage' => 'decimal:2',
        'marketplace_mode' => MarketplaceModeCast::class,
        'low_stock_threshold' => 'integer',
        'return_window_days' => 'integer',
        'seo_noindex_out_of_stock' => 'boolean',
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
