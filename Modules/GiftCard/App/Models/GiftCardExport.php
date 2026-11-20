<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\GiftCard\App\Enums\GiftCardWorkStatus;

final class GiftCardExport extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $guarded = ['id'];

    protected $casts = [
        'status' => GiftCardWorkStatus::class,
        'finished_at' => 'immutable_datetime',
        'expires_at' => 'immutable_datetime',
    ];
}
