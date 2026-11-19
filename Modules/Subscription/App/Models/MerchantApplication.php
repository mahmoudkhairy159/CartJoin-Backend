<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Subscription\App\Enums\ApplicationStatus;

final class MerchantApplication extends Model
{
    protected $fillable = ['reference', 'idempotency_key', 'business_name', 'owner_name', 'phone', 'email', 'requested_mode', 'requested_offer', 'plan_id', 'status', 'tenant_id', 'reviewer_id', 'review_notes', 'reviewed_at'];

    protected $casts = ['status' => ApplicationStatus::class, 'reviewed_at' => 'datetime', 'requested_mode' => 'integer', 'requested_offer' => 'array'];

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
