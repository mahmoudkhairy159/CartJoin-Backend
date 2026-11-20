<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\SettlementPayout\App\Enums\PayoutEvidenceOutcome;

class PayoutTransferEvidence extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    public $timestamps = false;

    protected $table = 'payout_transfer_evidence';

    protected $fillable = [
        'tenant_id', 'payout_id', 'transfer_cycle', 'outcome', 'evidence_reference', 'evidence_identity',
        'bank_account_fingerprint', 'transfer_identity', 'transfer_reference', 'amount', 'currency_id',
        'destination_fingerprint', 'transferred_at', 'verified_by_id', 'verified_by_type', 'verified_at',
    ];

    protected $hidden = ['evidence_reference', 'evidence_identity', 'bank_account_fingerprint', 'transfer_identity', 'destination_fingerprint'];

    protected $casts = [
        'outcome' => PayoutEvidenceOutcome::class,
        'evidence_reference' => 'encrypted',
        'amount' => 'decimal:2',
        'transferred_at' => 'immutable_datetime',
        'verified_at' => 'immutable_datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Payout transfer evidence is immutable.'));
        static::deleting(fn () => throw new \LogicException('Payout transfer evidence is immutable.'));
    }
}
