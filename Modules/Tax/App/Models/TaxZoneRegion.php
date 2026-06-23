<?php

declare(strict_types=1);

namespace Modules\Tax\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxZoneRegion extends Model
{
    protected $table = 'tax_zone_regions';

    protected $fillable = [
        'tax_zone_id',
        'region_type',
        'region_id',
    ];

    public function taxZone(): BelongsTo
    {
        return $this->belongsTo(TaxZone::class, 'tax_zone_id');
    }
}
