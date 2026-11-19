<?php

declare(strict_types=1);

namespace Modules\Review\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class ReviewDeliveryRequest extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $guarded = ['id'];

    protected $casts = ['due_at' => 'immutable_datetime', 'available_at' => 'immutable_datetime',
        'deadline_at' => 'immutable_datetime', 'baseline_at' => 'immutable_datetime',
        'sent_at' => 'immutable_datetime', 'skipped_at' => 'immutable_datetime', 'attempts' => 'integer'];

    public function channels(): HasMany
    {
        return $this->hasMany(ReviewReminderWork::class, 'request_id');
    }

    protected static function booted(): void
    {
        self::updating(function (self $row): void {
            foreach (['tenant_id', 'order_id', 'source_version', 'baseline_kind', 'baseline_at', 'recipient_user_id', 'contact_fingerprint', 'consent_notice_version', 'due_at', 'deadline_at'] as $field) {
                if ($row->isDirty($field)) {
                    throw new \DomainException('Reminder source facts and timing are immutable.');
                }
            }
        });
    }
}
