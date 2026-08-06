<?php

declare(strict_types=1);

namespace Modules\Reports\App\Models;

use Illuminate\Database\Eloquent\Model;

class CommerceReportSnapshot extends Model
{
    protected $table = 'commerce_report_snapshots';

    protected $fillable = ['tenant_id', 'report_type', 'period_granularity', 'period_start', 'period_end', 'data', 'generated_at'];

    protected $casts = [
        'data' => 'array',
        'period_start' => 'date:Y-m-d',
        'period_end' => 'date:Y-m-d',
        'generated_at' => 'datetime',
    ];
}
