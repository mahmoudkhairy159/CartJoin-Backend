<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\OrderReturn\App\Enums\ReturnStatus;

/**
 * Append-only transition audit (REQ-053-002). Rows are written, never
 * updated — hence no `updated_at`.
 */
class ReturnStatusHistory extends Model
{
    use BelongsToCurrentTenant;
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'return_status_history';

    protected $fillable = [
        'return_request_id',
        'tenant_id',
        'from_status',
        'to_status',
        'comment',
        'changed_by_type',
        'changed_by_id',
        'created_at',
    ];

    protected $casts = [
        'from_status' => ReturnStatus::class,
        'to_status' => ReturnStatus::class,
        'created_at' => 'datetime',
    ];

    public function returnRequest(): BelongsTo
    {
        return $this->belongsTo(ReturnRequest::class, 'return_request_id');
    }

    public function changedBy(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'changed_by_type', 'changed_by_id');
    }
}
