<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use App\Traits\HasActiveScope;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Loyalty\App\Enums\LoyaltyProgramStatus;
use Modules\Loyalty\App\Filters\LoyaltyProgramFilter;
use Modules\Tenant\App\Models\Tenant;

class LoyaltyProgram extends Model implements TranslatableContract
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasActiveScope,
        HasFactory,
        Translatable;
    use ImmutableTenantAssignment;

    protected $table = 'loyalty_programs';

    public $translatedAttributes = [
        'name',
        'slug',
        'description',
    ];

    protected $fillable = [
        'tenant_id',
        'public_id',
        'code',
        'status',
        'is_default',
        'points_per_currency_unit',
        'currency_per_point_redemption',
        'min_redemption_points',
        'max_redemption_percentage',
        'points_expiry_days',
        'first_order_bonus',
        'referral_bonus',
        'birthday_bonus',
        'review_published_bonus',
        'starts_at',
        'ends_at',
        'wind_down_ends_at',
        'timezone',
        'currency_id',
        'current_rule_version_id',
        'metadata',
    ];

    protected $casts = [
        'status' => LoyaltyProgramStatus::class,
        'is_default' => 'boolean',
        'points_per_currency_unit' => 'decimal:4',
        'currency_per_point_redemption' => 'decimal:4',
        'min_redemption_points' => 'integer',
        'max_redemption_percentage' => 'decimal:2',
        'points_expiry_days' => 'integer',
        'first_order_bonus' => 'integer',
        'referral_bonus' => 'integer',
        'birthday_bonus' => 'integer',
        'review_published_bonus' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'wind_down_ends_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(LoyaltyProgramFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function currentRuleVersion(): BelongsTo
    {
        return $this->belongsTo(LoyaltyProgramVersion::class, 'current_rule_version_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(LoyaltyProgramVersion::class, 'loyalty_program_id');
    }

    public function tiers(): HasMany
    {
        return $this->hasMany(LoyaltyTier::class, 'loyalty_program_id');
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(LoyaltyAccount::class, 'loyalty_program_id');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(LoyaltyProgramTranslation::class, 'loyalty_program_id');
    }
}
