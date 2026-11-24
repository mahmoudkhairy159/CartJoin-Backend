<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Subscription\App\Enums\SubscriptionStatus;

final class TenantSubscription extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $attributes = ['cancel_at_period_end' => 0, 'terms_revision' => 0];

    protected $fillable = ['tenant_id', 'plan_id', 'pending_plan_id', 'status', 'trial_ends_at', 'period_starts_at', 'period_ends_at', 'grace_ends_at', 'paid_grace_ends_at', 'cancel_at_period_end', 'cancelled_at', 'exception_code', 'exception_invoice_id', 'terms_revision', 'billing_anchor_day', 'billing_anchor_month', 'prepaid_invoice_id', 'capacity_packs', 'pending_capacity_packs', 'cancellation_scheduled_at'];

    protected $casts = ['status' => SubscriptionStatus::class, 'trial_ends_at' => 'datetime', 'period_starts_at' => 'datetime', 'period_ends_at' => 'datetime', 'grace_ends_at' => 'datetime', 'paid_grace_ends_at' => 'datetime', 'cancelled_at' => 'datetime', 'cancel_at_period_end' => 'boolean', 'terms_revision' => 'integer', 'capacity_packs' => 'array', 'pending_capacity_packs' => 'array', 'cancellation_scheduled_at' => 'datetime'];

    public function pendingPlan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'pending_plan_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }
}
