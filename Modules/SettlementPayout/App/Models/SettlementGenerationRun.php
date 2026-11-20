<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\SettlementPayout\App\Enums\SettlementGenerationRunStatus;

final class SettlementGenerationRun extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    protected $fillable = [
        'tenant_id', 'vendor_id', 'currency_id', 'period_start', 'period_end', 'timezone', 'requested_by_id',
        'status', 'revision', 'settlement_id', 'reason', 'blocking_source', 'finished_at',
    ];

    protected $casts = [
        'status' => SettlementGenerationRunStatus::class,
        'revision' => 'integer',
        'period_start' => 'immutable_datetime',
        'period_end' => 'immutable_datetime',
        'blocking_source' => 'array',
        'finished_at' => 'immutable_datetime',
    ];
}
