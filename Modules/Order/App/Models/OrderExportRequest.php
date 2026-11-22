<?php

declare(strict_types=1);

namespace Modules\Order\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\App\Models\ExportJob;

final class OrderExportRequest extends Model
{
    use BelongsToCurrentTenant;

    protected $fillable = [
        'tenant_id', 'export_job_id', 'actor_id', 'public_id', 'request_key',
        'request_hash', 'filters', 'branch_ids', 'max_order_id', 'lease',
    ];

    protected $casts = ['filters' => 'array', 'branch_ids' => 'array'];

    public function job(): BelongsTo
    {
        return $this->belongsTo(ExportJob::class, 'export_job_id');
    }
}
