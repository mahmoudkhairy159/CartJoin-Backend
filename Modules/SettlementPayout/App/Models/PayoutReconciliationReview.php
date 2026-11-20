<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

class PayoutReconciliationReview extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    protected $table = 'payout_reconciliation_reviews';

    protected $fillable = [
        'tenant_id', 'entry_id', 'classification_key', 'actor_id', 'reason', 'reviewed_at',
    ];

    protected $hidden = ['classification_key'];

    protected $casts = [
        'reviewed_at' => 'immutable_datetime',
    ];

    public $timestamps = false;

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Reconciliation acknowledgments are immutable.'));
        self::deleting(fn () => throw new \LogicException('Reconciliation acknowledgments are immutable.'));
    }
}
