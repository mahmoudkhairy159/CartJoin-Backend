<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\GiftCard\App\Enums\GiftCardApprovalAction;
use Modules\GiftCard\App\Enums\GiftCardApprovalStatus;

final class GiftCardStaffApproval extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $fillable = [
        'tenant_id', 'public_id', 'gift_card_id', 'currency_id', 'requested_by_id', 'reviewed_by_id',
        'action', 'status', 'amount', 'reason', 'review_reason', 'idempotency_key', 'fingerprint',
        'payload', 'reviewed_at',
    ];

    protected $hidden = ['payload', 'fingerprint', 'idempotency_key'];

    protected $casts = [
        'action' => GiftCardApprovalAction::class,
        'status' => GiftCardApprovalStatus::class,
        'amount' => 'decimal:2',
        'payload' => 'encrypted:array',
        'reviewed_at' => 'immutable_datetime',
    ];

    public function giftCard(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class);
    }
}
