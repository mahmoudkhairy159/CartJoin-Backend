<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Models;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Order\App\Models\OrderItem;
use Modules\Product\App\Models\Product;

class InvoiceItem extends Model implements TranslatableContract
{
    use HasFactory;
    use Translatable;

    public $translationModel = InvoiceItemTranslation::class;

    public $translatedAttributes = [
        'name',
        'description',
    ];

    protected $fillable = [
        'invoice_id',
        'order_item_id',
        'product_id',
        'vendor_id',
        'sku',
        'quantity',
        'unit_price',
        'line_subtotal',
        'discount_amount',
        'coupon_discount',
        'tenant_coupon_funding',
        'tax_amount',
        'line_total',
        'tax_rate',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price' => 'decimal:2',
        'line_subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'coupon_discount' => 'decimal:2',
        'tenant_coupon_funding' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'line_total' => 'decimal:2',
        'tax_rate' => 'decimal:2',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function translations(): HasMany
    {
        return $this->hasMany(InvoiceItemTranslation::class, 'invoice_item_id');
    }
}
