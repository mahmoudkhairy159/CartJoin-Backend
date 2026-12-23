<?php

declare(strict_types=1);

namespace Modules\Cart\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Scopes\ActiveScope;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Modules\Cart\App\Filters\CartFilter;
use Modules\Coupon\App\Models\Coupon;
use Modules\Currency\App\Models\Currency;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

class Cart extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;

    protected $table = 'carts';

    protected $attributes = ['basket_version' => 1];

    protected static function booted(): void
    {
        static::creating(static function (Cart $cart): void {
            $cart->purchase_cycle = (string) Str::uuid();
        });
    }

    protected $fillable = [
        'tenant_id',
        'user_id',
        'coupon_id',
        'coupon_code',
        'coupon_discount',
        'currency_id',
        'subtotal',
        'discount_total',
        'tax_total',
        'shipping_total',
        'grand_total',
        'expires_at',
    ];

    protected $casts = [
        'basket_version' => 'integer',
        'buyer_action_revision' => 'integer',
        'buyer_action_at' => 'immutable_datetime',
        'buyer_action_is_test' => 'boolean',
        'coupon_discount' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'discount_total' => 'decimal:2',
        'tax_total' => 'decimal:2',
        'shipping_total' => 'decimal:2',
        'grand_total' => 'decimal:2',
        'expires_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(CartFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class, 'cart_id');
    }

    /**
     * Applied coupon (soft ref; Coupon module ships the binding later).
     */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class)->withoutGlobalScope(ActiveScope::class);
    }

    // ----- Scopes -----

    /**
     * Carts whose expires_at is null or in the future.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
        });
    }

    /**
     * Carts whose expires_at has passed.
     */
    public function scopeExpired(Builder $query): Builder
    {
        return $query->whereNotNull('expires_at')->where('expires_at', '<=', now());
    }

    /**
     * True when the cart's expires_at is set and in the past.
     */
    public function isExpired(): bool
    {
        return $this->expires_at !== null
            && $this->expires_at->lessThanOrEqualTo(now());
    }
}
