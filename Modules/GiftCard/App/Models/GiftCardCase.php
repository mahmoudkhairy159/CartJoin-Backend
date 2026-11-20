<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\GiftCard\App\Enums\GiftCardCaseKind;
use Modules\GiftCard\App\Enums\GiftCardCaseSeverity;
use Modules\GiftCard\App\Enums\GiftCardCaseStatus;

final class GiftCardCase extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $table = 'gift_card_operation_cases';

    protected $guarded = ['id'];

    protected $casts = [
        'kind' => GiftCardCaseKind::class,
        'status' => GiftCardCaseStatus::class,
        'severity' => GiftCardCaseSeverity::class,
        'evidence' => 'array',
        'expected_amount' => 'decimal:2',
        'actual_amount' => 'decimal:2',
        'version' => 'integer',
        'notification_sequence' => 'integer',
        'notification_due_at' => 'immutable_datetime',
        'notification_sent_at' => 'immutable_datetime',
        'escalated_at' => 'immutable_datetime',
        'verified_at' => 'immutable_datetime',
        'resolved_at' => 'immutable_datetime',
        'first_seen_at' => 'immutable_datetime',
        'last_seen_at' => 'immutable_datetime',
    ];
}
