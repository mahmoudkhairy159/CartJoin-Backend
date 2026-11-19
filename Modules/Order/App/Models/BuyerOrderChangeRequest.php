<?php

declare(strict_types=1);

namespace Modules\Order\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Order\App\Enums\BuyerOrderChangeDecision;

final class BuyerOrderChangeRequest extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $fillable = [
        'tenant_id', 'buyer_id', 'invoice_id', 'order_id', 'order_item_id', 'request_key', 'amendment_key',
        'quantity_reduction_id', 'version', 'quantity', 'reason', 'decision', 'revision', 'reviewed_by_id',
        'review_reason', 'reviewed_at',
    ];

    protected $casts = [
        'decision' => BuyerOrderChangeDecision::class,
        'quantity' => 'integer',
        'revision' => 'integer',
        'version' => 'integer',
        'reviewed_at' => 'immutable_datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
