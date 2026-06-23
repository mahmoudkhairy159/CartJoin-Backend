<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Loyalty\App\Filters\LoyaltyTierFilter;

class LoyaltyTier extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'loyalty_tiers';

    protected $fillable = [
        'loyalty_program_id',
        'name',
        'min_points_required',
        'earn_multiplier',
        'benefits',
    ];

    protected $casts = [
        'min_points_required' => 'integer',
        'earn_multiplier' => 'decimal:2',
        'benefits' => 'array',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(LoyaltyTierFilter::class);
    }

    public function loyaltyProgram(): BelongsTo
    {
        return $this->belongsTo(LoyaltyProgram::class, 'loyalty_program_id');
    }
}
