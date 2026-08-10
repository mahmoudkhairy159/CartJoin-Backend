<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Loyalty\App\Enums\LoyaltyLotStatus;
use Modules\Tenant\App\Models\Tenant;

class LoyaltyPointLot extends Model
{
    use BelongsToCurrentTenant;
    use HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'loyalty_point_lots';

    protected $fillable = [
        'tenant_id', 'public_id', 'loyalty_account_id', 'source_transaction_id',
        'program_version_id', 'original_points', 'remaining_points', 'reserved_points',
        'earned_at', 'expires_at', 'status', 'lock_version',
    ];

    protected $casts = [
        'status' => LoyaltyLotStatus::class,
        'original_points' => 'integer',
        'remaining_points' => 'integer',
        'reserved_points' => 'integer',
        'earned_at' => 'datetime',
        'expires_at' => 'datetime',
        'lock_version' => 'integer',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function loyaltyAccount(): BelongsTo
    {
        return $this->belongsTo(LoyaltyAccount::class, 'loyalty_account_id');
    }

    public function sourceTransaction(): BelongsTo
    {
        return $this->belongsTo(LoyaltyTransaction::class, 'source_transaction_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(LoyaltyReservationAllocation::class, 'point_lot_id');
    }
}
