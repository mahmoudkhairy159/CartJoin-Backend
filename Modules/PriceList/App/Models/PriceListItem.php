<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\PriceList\App\Filters\PriceListItemFilter;

class PriceListItem extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'price_list_items';

    protected $fillable = [
        'price_list_id',
        'variant_id',
        'price',
        'min_quantity',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'min_quantity' => 'integer',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(PriceListItemFilter::class);
    }

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class, 'price_list_id');
    }
}
