<?php

declare(strict_types=1);

namespace Modules\Cart\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Cart\App\Filters\CartItemFilter;
use Modules\Tenant\App\Models\Tenant;

class CartItem extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'cart_items';

    protected $fillable = [
        'cart_id',
        'tenant_id',
        'variant_id',
        'quantity',
        'unit_price',
        'unit_discount',
        'tax_amount',
        'line_total',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price' => 'decimal:2',
        'unit_discount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'line_total' => 'decimal:2',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(CartItemFilter::class);
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class, 'cart_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
