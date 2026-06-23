<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Models;

use App\Traits\HasActiveScope;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Loyalty\App\Filters\LoyaltyProgramFilter;
use Modules\Tenant\App\Models\Tenant;

class LoyaltyProgram extends Model implements TranslatableContract
{
    use Filterable,
        HasActiveScope,
        HasFactory,
        Translatable;

    protected $table = 'loyalty_programs';

    public $translatedAttributes = [
        'name',
        'slug',
        'description',
    ];

    protected $fillable = [
        'tenant_id',
        'code',
        'is_active',
        'points_per_currency_unit',
        'currency_per_point_redemption',
        'min_redemption_points',
        'max_redemption_percentage',
        'points_expiry_days',
        'first_order_bonus',
        'referral_bonus',
        'birthday_bonus',
        'review_published_bonus',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'points_per_currency_unit' => 'decimal:4',
        'currency_per_point_redemption' => 'decimal:4',
        'min_redemption_points' => 'integer',
        'max_redemption_percentage' => 'decimal:2',
        'points_expiry_days' => 'integer',
        'first_order_bonus' => 'integer',
        'referral_bonus' => 'integer',
        'birthday_bonus' => 'integer',
        'review_published_bonus' => 'integer',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(LoyaltyProgramFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function tiers(): HasMany
    {
        return $this->hasMany(LoyaltyTier::class, 'loyalty_program_id');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(LoyaltyProgramTranslation::class, 'loyalty_program_id');
    }
}
