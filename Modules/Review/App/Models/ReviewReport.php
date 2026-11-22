<?php

declare(strict_types=1);

namespace Modules\Review\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Modules\Review\App\Enums\ReviewReportReason;

final class ReviewReport extends Model
{
    use BelongsToCurrentTenant;

    protected $fillable = ['tenant_id', 'review_id', 'reporter_id', 'reason', 'resolved_at'];

    protected $casts = ['reason' => ReviewReportReason::class, 'resolved_at' => 'datetime'];
}
