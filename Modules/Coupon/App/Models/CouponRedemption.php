<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Coupon\App\Filters\CouponRedemptionFilter;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

class CouponRedemption extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;

    protected $table = 'coupon_redemptions';

    public const UPDATED_AT = null;

    protected $fillable = [
        'coupon_id',
        'tenant_id',
        'user_id',
        'order_id',
        'invoice_id',
        'currency_id',
        'coupon_code',
        'discount_amount',
        'shipping_discount_amount',
        'first_order_only',
        'status',
        'confirmed_at',
        'released_at',
    ];

    protected $casts = [
        'discount_amount' => 'decimal:2',
        'shipping_discount_amount' => 'decimal:2',
        'first_order_only' => 'boolean',
        'created_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'released_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(CouponRedemptionFilter::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class, 'coupon_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
