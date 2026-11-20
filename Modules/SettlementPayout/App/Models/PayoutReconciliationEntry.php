<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Model;
use Modules\SettlementPayout\App\Enums\PayoutReconciliationEntryType;
use Modules\SettlementPayout\App\Enums\PayoutReconciliationStatus;
use Modules\SettlementPayout\App\Filters\PayoutReconciliationEntryFilter;

class PayoutReconciliationEntry extends Model
{
    use BelongsToCurrentTenant;
    use Filterable;
    use ImmutableTenantAssignment;

    protected $table = 'payout_reconciliation_entries';

    protected $fillable = [
        'tenant_id', 'import_id', 'account_key', 'line_reference', 'content_hash', 'transfer_reference',
        'original_transfer_reference', 'payout_number', 'destination_reference', 'currency_code', 'amount', 'occurred_at',
        'entry_type', 'status', 'candidate_payout_id', 'findings', 'classification_key', 'classified_at',
    ];

    protected $hidden = ['account_key', 'content_hash', 'destination_reference', 'classification_key'];

    protected $casts = [
        'destination_reference' => 'encrypted', 'amount' => 'decimal:2', 'occurred_at' => 'immutable_datetime',
        'entry_type' => PayoutReconciliationEntryType::class, 'status' => PayoutReconciliationStatus::class,
        'findings' => 'array', 'classified_at' => 'immutable_datetime', 'acknowledged_at' => 'immutable_datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(PayoutReconciliationEntryFilter::class);
    }

    protected static function booted(): void
    {
        self::updating(function (self $entry): void {
            if ($entry->isDirty(['import_id', 'account_key', 'line_reference', 'content_hash', 'transfer_reference',
                'original_transfer_reference', 'payout_number', 'destination_reference', 'currency_code', 'amount', 'occurred_at', 'entry_type'])) {
                throw new \LogicException('Imported bank entries are immutable.');
            }
        });
        self::deleting(fn () => throw new \LogicException('Imported bank entries are immutable.'));
    }
}
