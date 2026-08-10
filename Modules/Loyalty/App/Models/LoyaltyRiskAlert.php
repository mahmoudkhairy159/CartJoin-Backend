<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Loyalty\App\Enums\LoyaltyRiskAlertStatus;
use Modules\Tenant\App\Models\Tenant;

class LoyaltyRiskAlert extends Model
{
    use BelongsToCurrentTenant;
    use HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'loyalty_risk_alerts';

    protected $fillable = [
        'tenant_id', 'public_id', 'loyalty_account_id', 'order_id', 'refund_id',
        'adjustment_request_id', 'type', 'severity', 'status', 'evidence',
        'assigned_type', 'assigned_id', 'resolver_type', 'resolver_id',
        'resolved_at', 'resolution_note',
    ];

    protected $casts = [
        'status' => LoyaltyRiskAlertStatus::class,
        'evidence' => 'array',
        'resolved_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function loyaltyAccount(): BelongsTo
    {
        return $this->belongsTo(LoyaltyAccount::class, 'loyalty_account_id');
    }

    public function adjustmentRequest(): BelongsTo
    {
        return $this->belongsTo(LoyaltyAdjustmentRequest::class, 'adjustment_request_id');
    }

    public function assigned(): BelongsTo
    {
        return $this->morphTo();
    }

    public function resolver(): BelongsTo
    {
        return $this->morphTo();
    }
}
