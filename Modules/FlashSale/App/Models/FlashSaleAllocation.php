<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Modules\FlashSale\App\Enums\FlashSaleAllocationStatus;

final class FlashSaleAllocation extends Model
{
    use BelongsToCurrentTenant;

    protected $guarded = [];

    protected $casts = [
        'status' => FlashSaleAllocationStatus::class,
        'expires_at' => 'immutable_datetime',
        'quantity' => 'integer',
        'vendor_proposal_id' => 'integer',
    ];
}
