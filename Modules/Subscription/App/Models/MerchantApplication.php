<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Subscription\App\Enums\ApplicationStatus;

final class MerchantApplication extends Model
{
    public const int SOURCE_PUBLIC_APPLICATION = 1;

    public const int SOURCE_PLATFORM_PROVISIONING = 2;

    protected $attributes = ['source' => self::SOURCE_PUBLIC_APPLICATION];

    protected $fillable = ['reference', 'idempotency_key', 'business_name', 'owner_name', 'phone', 'email', 'requested_mode', 'requested_offer', 'plan_id', 'status', 'tenant_id', 'reviewer_id', 'review_notes', 'reviewed_at', 'source', 'provisioning_fingerprint', 'duplicate_key', 'revision', 'correction_message', 'pending_offer_plan_id', 'accepted_offer_plan_id', 'linked_application_id'];

    protected $hidden = ['provisioning_fingerprint', 'duplicate_key', 'submission_snapshot', 'correction_challenge', 'correction_code_hash'];

    protected $casts = ['status' => ApplicationStatus::class, 'reviewed_at' => 'datetime', 'requested_mode' => 'integer', 'requested_offer' => 'array', 'submission_snapshot' => 'encrypted:array', 'source' => 'integer'];

    /** @return array{plan_id: int|null}|null */
    public function requestedOffer(): ?array
    {
        if ($this->requested_offer !== null) {
            return $this->requested_offer;
        }

        // Legacy approval could overwrite the only record of the requested plan.
        if (in_array($this->status, [ApplicationStatus::APPROVED, ApplicationStatus::PROVISIONED], true)) {
            return null;
        }

        return ['plan_id' => $this->plan_id === null ? null : (int) $this->plan_id];
    }

    protected static function booted(): void
    {
        self::updating(function (self $application): void {
            if ($application->getOriginal('requested_offer') !== null && $application->isDirty('requested_offer')) {
                throw new \DomainException('The original application offer is immutable.');
            }
        });
    }
}
