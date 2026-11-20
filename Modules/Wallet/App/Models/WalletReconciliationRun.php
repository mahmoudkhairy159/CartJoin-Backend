<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\Wallet\App\Enums\WalletReviewRunStatus;

final class WalletReconciliationRun extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $casts = ['status' => WalletReviewRunStatus::class, 'completed_at' => 'immutable_datetime'];
}
