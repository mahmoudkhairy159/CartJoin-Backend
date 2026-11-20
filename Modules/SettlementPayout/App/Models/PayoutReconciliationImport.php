<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

class PayoutReconciliationImport extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    protected $table = 'payout_reconciliation_imports';

    protected $fillable = [
        'tenant_id', 'account_key', 'account_reference', 'statement_reference', 'content_hash',
        'requested_by_id', 'row_count', 'replayed_rows', 'completed_at', 'failed_at',
    ];

    protected $attributes = ['dispatch_version' => 1];

    protected $hidden = ['account_key', 'account_reference', 'content_hash', 'dispatch_version'];

    protected $casts = [
        'account_reference' => 'encrypted', 'completed_at' => 'immutable_datetime', 'failed_at' => 'immutable_datetime',
        'dispatch_version' => 'integer',
    ];

    protected static function booted(): void
    {
        self::updating(function (self $import): void {
            if ($import->isDirty(['account_key', 'account_reference', 'statement_reference', 'content_hash', 'requested_by_id', 'row_count'])) {
                throw new \LogicException('Imported bank statement metadata is immutable.');
            }
        });
        self::deleting(fn () => throw new \LogicException('Imported bank statements are immutable.'));
    }
}
