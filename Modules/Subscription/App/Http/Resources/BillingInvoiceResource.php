<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Subscription\App\Enums\BillingInvoiceStatus;
use Modules\Subscription\App\Support\BillingEnvironment;

final class BillingInvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'tenant_id' => $this->tenant_id, 'number' => $this->number, 'plan_id' => $this->plan_id, 'plan_snapshot' => $this->plan_snapshot,
            'currency_code' => $this->currency_code, 'subtotal' => $this->subtotal, 'tax_total' => $this->tax_total, 'total' => $this->total,
            'status' => $this->status->value, 'status_label' => $this->status->label(), 'is_test' => $this->is_test,
            'live_payment_available' => ! $this->is_test && in_array($this->status, [BillingInvoiceStatus::PENDING, BillingInvoiceStatus::FAILED], true)
                && $this->period_ends_at->isFuture() && bccomp($this->total, '0.00', 2) > 0 && BillingEnvironment::livePaymentsAvailable($this->currency_code),
            'period_starts_at' => $this->period_starts_at->toIso8601String(), 'period_ends_at' => $this->period_ends_at->toIso8601String(),
            'period_starts_on_settlement' => (bool) ($this->request_snapshot['period_starts_on_settlement'] ?? false),
            'paid_at' => $this->paid_at?->toIso8601String(), 'due_at' => $this->due_at->toIso8601String(), 'payment_reference' => $this->payment_reference, 'failure_code' => $this->failure_code];
    }
}
