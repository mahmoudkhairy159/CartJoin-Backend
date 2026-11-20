<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Currency\App\Models\Currency;
use Modules\SettlementPayout\App\Enums\SettlementPaymentEvidenceKind;

final class SettlementPaymentEvidence extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $table = 'settlement_payment_evidence';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'kind' => SettlementPaymentEvidenceKind::class,
        'amount' => 'decimal:2',
        'seller_effect' => 'decimal:2',
        'seller_principal' => 'decimal:2',
        'movement_amount' => 'decimal:2',
        'approved' => 'boolean',
        'effective_at' => 'immutable_datetime',
        'ledger_effective_at' => 'immutable_datetime',
        'submitted_at' => 'immutable_datetime',
        'reviewed_at' => 'immutable_datetime',
        'posted_at' => 'immutable_datetime',
    ];

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
