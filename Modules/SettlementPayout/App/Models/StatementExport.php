<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Models;

use App\Enums\Tenancy\Surface;
use Illuminate\Database\Eloquent\Model;
use Modules\SettlementPayout\App\Enums\StatementExportStatus;
use Modules\SettlementPayout\App\Enums\StatementExportType;

final class StatementExport extends Model
{
    protected $table = 'finance_statement_exports';

    protected $guarded = ['id'];

    protected $casts = [
        'statement_type' => StatementExportType::class,
        'tenant_id' => 'integer',
        'vendor_id' => 'integer',
        'currency_id' => 'integer',
        'actor_surface' => Surface::class,
        'actor_id' => 'integer',
        'period_start' => 'immutable_datetime',
        'period_end' => 'immutable_datetime',
        'status' => StatementExportStatus::class,
        'attempts' => 'integer',
        'available_at' => 'immutable_datetime',
        'expires_at' => 'immutable_datetime',
    ];
}
