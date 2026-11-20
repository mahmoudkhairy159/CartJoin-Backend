<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class PayoutReturnPosting extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'entry_id', 'payout_id', 'vendor_id', 'currency_id', 'transfer_reference',
        'amount', 'effective_at', 'recorded_at', 'reviewed_by_id', 'reason'];

    protected $casts = ['amount' => 'decimal:2', 'effective_at' => 'immutable_datetime', 'recorded_at' => 'immutable_datetime'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('A posted payout return is immutable.'));
        self::deleting(fn () => throw new \LogicException('A posted payout return is immutable.'));
    }
}
