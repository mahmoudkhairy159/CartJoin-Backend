<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Modules\SettlementPayout\App\Enums\SettlementPaymentEvidenceKind;

final class SettlementPaymentEvidence extends Model
{
    use BelongsToCurrentTenant;

    protected $table = 'settlement_payment_evidence';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'kind' => SettlementPaymentEvidenceKind::class,
        'amount' => 'decimal:2',
        'seller_effect' => 'decimal:2',
        'approved' => 'boolean',
        'effective_at' => 'immutable_datetime',
        'submitted_at' => 'immutable_datetime',
        'reviewed_at' => 'immutable_datetime',
        'posted_at' => 'immutable_datetime',
    ];
}
