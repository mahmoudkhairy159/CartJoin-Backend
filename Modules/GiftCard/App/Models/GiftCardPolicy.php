<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\GiftCard\App\Enums\GiftCardPolicyStatus;
use Modules\GiftCard\App\Enums\GiftCardType;

final class GiftCardPolicy extends Model
{
    use BelongsToCurrentTenant;
    use HasFactory;
    use ImmutableTenantAssignment;

    protected $fillable = ['tenant_id', 'card_type', 'denominations', 'minimum_amount', 'maximum_amount', 'approval_threshold', 'expiry_days', 'purchase_refundable', 'stacking_enabled', 'maximum_cards_per_order', 'reservation_ttl_minutes', 'notify_on_issue', 'notify_on_redemption', 'notify_before_expiry', 'status', 'created_by_type', 'created_by_id', 'updated_by_type', 'updated_by_id'];

    protected $casts = ['card_type' => GiftCardType::class, 'denominations' => 'array', 'minimum_amount' => 'decimal:2', 'maximum_amount' => 'decimal:2', 'approval_threshold' => 'decimal:2', 'purchase_refundable' => 'boolean', 'stacking_enabled' => 'boolean', 'notify_on_issue' => 'boolean', 'notify_on_redemption' => 'boolean', 'notify_before_expiry' => 'boolean', 'status' => GiftCardPolicyStatus::class];
}
