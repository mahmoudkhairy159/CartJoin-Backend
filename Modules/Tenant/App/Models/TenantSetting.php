<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Area\App\Models\City;
use Modules\Area\App\Models\Country;
use Modules\Area\App\Models\State;
use Modules\Tenant\App\Filters\TenantSettingFilter;

/**
 * One configuration row per tenant.
 *
 * Two columns are DERIVED and must not be written by an API surface:
 *   - `timezone` — TenantSettingObserver copies it from the shipping-origin
 *     country's IANA zone.
 *   - `tax_rate` — Modules\Tax's TaxObserver mirrors the tenant's active tax
 *     rate here.
 * Both are absent from the settings registry, so a client that PUTs them is
 * rejected 422 as an unknown key rather than silently overwriting a value the
 * next observer run would revert.
 */
class TenantSetting extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;

    protected $table = 'tenant_settings';

    protected $fillable = [
        'tenant_id',
        'currency_id',
        'timezone',
        'default_locale',
        'tax_rate',
        'shipping_origin_country_id',
        'shipping_origin_state_id',
        'shipping_origin_city_id',
        'allow_guest_checkout',
        'wallet_spend_limit_percent',
        'vendor_marketplace_enabled',
        'return_window_days',
        'payout_hold_days',
        'vendor_product_auto_publish',
        'review_auto_approve',
        'review_inbox_invitations',
        'seo_google_analytics_id',
        'seo_google_tag_manager_id',
        'seo_facebook_pixel_id',
        'seo_robots_custom',
        'seo_noindex_out_of_stock',
        'seo_sitemap_change_frequency',
    ];

    protected $casts = [
        'tax_rate' => 'decimal:4',
        'wallet_spend_limit_percent' => 'integer',
        'return_window_days' => 'integer',
        'payout_hold_days' => 'integer',
        'seo_noindex_out_of_stock' => 'boolean',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(TenantSettingFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function shippingOriginCountry(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'shipping_origin_country_id');
    }

    public function shippingOriginState(): BelongsTo
    {
        return $this->belongsTo(State::class, 'shipping_origin_state_id');
    }

    public function shippingOriginCity(): BelongsTo
    {
        return $this->belongsTo(City::class, 'shipping_origin_city_id');
    }
}
