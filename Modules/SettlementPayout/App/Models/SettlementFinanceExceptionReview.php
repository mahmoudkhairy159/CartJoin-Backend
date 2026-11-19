<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\SettlementPayout\App\Enums\SettlementExceptionReviewAction;
use Modules\SettlementPayout\App\Enums\SettlementExceptionStatus;

final class SettlementFinanceExceptionReview extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $guarded = ['id'];

    protected $casts = [
        'actor_id' => 'integer',
        'action' => SettlementExceptionReviewAction::class,
        'resulting_status' => SettlementExceptionStatus::class,
    ];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Finance exception reviews are immutable.'));
        self::deleting(fn () => throw new \LogicException('Finance exception reviews are retained.'));
    }
}
