<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Loyalty\App\Enums\LoyaltyAdjustmentStatus;
use Modules\Tenant\App\Models\Tenant;

class LoyaltyAdjustmentRequest extends Model
{
    use BelongsToCurrentTenant;
    use HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'loyalty_adjustment_requests';

    protected $fillable = [
        'tenant_id', 'public_id', 'loyalty_account_id', 'program_version_id',
        'points', 'reason_code', 'explanation', 'credit_expiry_policy', 'credit_expires_at',
        'status', 'maker_type', 'maker_id', 'checker_type', 'checker_id',
        'step_up_verified_at', 'idempotency_key', 'posted_transaction_id',
        'decision_note', 'decided_at',
    ];

    protected $casts = [
        'status' => LoyaltyAdjustmentStatus::class,
        'points' => 'integer',
        'credit_expires_at' => 'datetime',
        'step_up_verified_at' => 'datetime',
        'decided_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function loyaltyAccount(): BelongsTo
    {
        return $this->belongsTo(LoyaltyAccount::class, 'loyalty_account_id');
    }

    public function postedTransaction(): BelongsTo
    {
        return $this->belongsTo(LoyaltyTransaction::class, 'posted_transaction_id');
    }

    public function maker(): BelongsTo
    {
        return $this->morphTo();
    }

    public function checker(): BelongsTo
    {
        return $this->morphTo();
    }
}
