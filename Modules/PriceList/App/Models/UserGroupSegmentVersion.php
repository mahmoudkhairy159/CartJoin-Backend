<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;

final class UserGroupSegmentVersion extends Model
{
    use BelongsToCurrentTenant;

    protected $guarded = ['id'];

    protected $casts = [
        'minimum_net_spend' => 'decimal:2',
        'evaluated_at' => 'datetime',
        'evaluation_failed_at' => 'datetime',
    ];
}
