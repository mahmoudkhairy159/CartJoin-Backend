<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceListVersionItem extends Model
{
    protected $casts = [
        'price' => 'decimal:2',
        'min_quantity' => 'integer',
        'vendor_agreement' => 'array',
    ];

    public function version(): BelongsTo
    {
        return $this->belongsTo(PriceListVersion::class, 'price_list_version_id');
    }
}
