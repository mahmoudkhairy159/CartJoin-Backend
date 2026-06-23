<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Loyalty\App\Filters\LoyaltyAccountFilter;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

class LoyaltyAccount extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'loyalty_accounts';

    protected $fillable = [
        'tenant_id',
        'user_id',
        'loyalty_program_id',
        'tier_id',
        'points_balance',
        'lifetime_points_earned',
    ];

    protected $casts = [
        'points_balance' => 'integer',
        'lifetime_points_earned' => 'integer',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(LoyaltyAccountFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function loyaltyProgram(): BelongsTo
    {
        return $this->belongsTo(LoyaltyProgram::class, 'loyalty_program_id');
    }

    public function tier(): BelongsTo
    {
        return $this->belongsTo(LoyaltyTier::class, 'tier_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(LoyaltyTransaction::class, 'loyalty_account_id');
    }
}
