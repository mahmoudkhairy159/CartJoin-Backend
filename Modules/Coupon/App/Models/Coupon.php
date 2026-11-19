<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use App\Traits\HasActiveScope;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Category\App\Models\Category;
use Modules\Core\App\Casts\IntegerEnumName;
use Modules\Core\App\Traits\TracksUserActionsTrait;
use Modules\Coupon\App\Enums\CouponTypeCode;
use Modules\Coupon\App\Filters\CouponFilter;
use Modules\Currency\App\Models\Currency;
use Modules\Product\App\Models\Product;
use Modules\Tenant\App\Models\Tenant;

class Coupon extends Model implements TranslatableContract
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;
    use Filterable,
        HasActiveScope,
        HasFactory,
        // Stamps created_by/updated_by morphs, which the migration created
        // but nothing ever wrote before. Supplies createdBy()/updatedBy().
        TracksUserActionsTrait,
        Translatable;

    protected $table = 'coupons';

    public $translatedAttributes = [
        'name',
        'slug',
        'description',
    ];

    protected $fillable = [
        'tenant_id',
        'coupon_batch_id',
        'currency_id',
        'code',
        'type',
        'value',
        'min_order_amount',
        'max_discount_amount',
        'usage_limit_global',
        'usage_limit_per_user',
        'used_count',
        'is_active',
        'is_stackable',
        'starts_at',
        'ends_at',
        'first_order_only',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
    ];

    protected $casts = [
        'type' => IntegerEnumName::class.':'.CouponTypeCode::class,
        'value' => 'decimal:2',
        'min_order_amount' => 'decimal:2',
        'max_discount_amount' => 'decimal:2',

        // Whether this coupon may combine with other discounts. Read by
        // Pricing's CouponStage through CouponPriceResolverInterface.
        'is_stackable' => 'boolean',
        'first_order_only' => 'boolean',

        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(CouponFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * The denomination of fixed savings, minimum spend and maximum savings.
     * Without an explicit currency, amounts use the store checkout currency.
     */
    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function translations(): HasMany
    {
        return $this->hasMany(CouponTranslation::class, 'coupon_id');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(
            Product::class,
            'coupon_products',
            'coupon_id',
            'product_id'
        );
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(
            Category::class,
            'coupon_categories',
            'coupon_id',
            'category_id'
        );
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class, 'coupon_id');
    }
}
