<?php

declare(strict_types=1);

namespace Modules\Cart\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Cart\App\Filters\CartFilter;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

class Cart extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'carts';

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
}
