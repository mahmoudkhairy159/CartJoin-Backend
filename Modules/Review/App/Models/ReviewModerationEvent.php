<?php

declare(strict_types=1);

namespace Modules\Review\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Modules\Review\App\Enums\ReviewModerationAction;
use Modules\Review\App\Enums\ReviewStatus;

class ReviewModerationEvent extends Model
{
    use BelongsToCurrentTenant;

    protected $fillable = [
        'tenant_id', 'review_id', 'revision', 'action', 'previous_status', 'status', 'actor_type', 'actor_id', 'reason',
    ];

    protected $casts = [
        'revision' => 'integer',
        'action' => ReviewModerationAction::class,
        'previous_status' => ReviewStatus::class,
        'status' => ReviewStatus::class,
    ];
}
