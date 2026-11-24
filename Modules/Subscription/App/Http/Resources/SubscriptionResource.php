<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class SubscriptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'tenant_id' => $this->tenant_id, 'plan' => new PlanResource($this->plan), 'pending_plan_id' => $this->pending_plan_id, 'pending_plan' => $this->pendingPlan ? new PlanResource($this->pendingPlan) : null,
            'status' => $this->status->value, 'status_label' => $this->status->label(), 'trial_ends_at' => $this->trial_ends_at?->toIso8601String(),
            'period_starts_at' => $this->period_starts_at->toIso8601String(), 'period_ends_at' => $this->period_ends_at->toIso8601String(),
            'grace_ends_at' => $this->grace_ends_at?->toIso8601String(), 'prepaid_invoice_id' => $this->prepaid_invoice_id,
            'cancel_at_period_end' => $this->cancel_at_period_end,
            'exception_code' => $this->exception_code, 'exception_invoice_id' => $this->exception_invoice_id];
    }
}
