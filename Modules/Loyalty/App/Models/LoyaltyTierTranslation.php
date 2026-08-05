<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tenant\App\Models\Tenant;

class LoyaltyTierTranslation extends Model
{
    protected $table = 'loyalty_tier_translations';

    protected $fillable = [
        'tenant_id',
        'loyalty_tier_id',
        'locale',
        'name',
        'description',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function tier(): BelongsTo
    {
        return $this->belongsTo(LoyaltyTier::class, 'loyalty_tier_id');
    }
}
