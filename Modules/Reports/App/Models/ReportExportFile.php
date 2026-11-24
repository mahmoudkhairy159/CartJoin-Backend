<?php

declare(strict_types=1);

namespace Modules\Reports\App\Models;

use Illuminate\Database\Eloquent\Model;

final class ReportExportFile extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'actor_type' => 'integer',
        'tenant_id' => 'integer',
        'vendor_id' => 'integer',
        'actor_id' => 'integer',
        'status' => 'integer',
        'attempts' => 'integer',
        'export_filters' => 'array',
        'period_granularity' => 'integer',
        'definition_version' => 'integer',
        'period_start' => 'immutable_date',
        'period_end' => 'immutable_date',
        'available_at' => 'immutable_datetime',
        'expires_at' => 'immutable_datetime',
        'cleaned_at' => 'immutable_datetime',
    ];
}
