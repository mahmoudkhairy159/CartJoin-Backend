<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Enums\BillingInvoiceStatus;
use Modules\Subscription\App\Enums\HostedPaymentSessionStatus;
use Modules\Subscription\App\Support\BillingEnvironment;

final class BillingInvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $session = $this->hostedSession;
        $deadline = $this->request_snapshot['payment_deadline'] ?? null;
        $review = $session !== null && $session->resolved_at === null
            && ($session->status !== HostedPaymentSessionStatus::READY || ! $session->expires_at?->isFuture());
        $payable = ! $review && ! $this->is_test && isset($this->request_snapshot['tax_policy'])
            && in_array($this->status, [BillingInvoiceStatus::PENDING, BillingInvoiceStatus::FAILED], true)
            && ($deadline === null || now()->lt($deadline)) && $this->period_ends_at->isFuture()
            && bccomp($this->total, '0.00', 2) > 0 && BillingEnvironment::livePaymentsAvailable($this->currency_code)
            && app(SubscriptionServiceInterface::class)->canCollectInvoice((int) $this->tenant_id, $this->resource);

        return ['id' => $this->id, 'tenant_id' => $this->tenant_id, 'number' => $this->number, 'plan_id' => $this->plan_id, 'plan_snapshot' => $this->plan_snapshot,
            'currency_code' => $this->currency_code, 'subtotal' => $this->subtotal, 'tax_total' => $this->tax_total, 'total' => $this->total,
            'status' => $this->status->value, 'status_label' => $this->status->label(), 'is_test' => $this->is_test,
            'live_payment_available' => $payable, 'payable' => $payable,
            'can_reconcile_provider_payment' => $session !== null,
            'payment_state' => $review ? 'review' : ($this->status === BillingInvoiceStatus::PAID ? 'paid' : ($session !== null ? 'processing' : 'unstarted')),
            'discount_total' => $this->request_snapshot['discount_total'] ?? '0.00',
            'tax_policy' => $this->request_snapshot['tax_policy'] ?? null,
            'payment_deadline' => $deadline,
            'period_starts_at' => $this->period_starts_at->toIso8601String(), 'period_ends_at' => $this->period_ends_at->toIso8601String(),
            'period_starts_on_settlement' => (bool) ($this->request_snapshot['period_starts_on_settlement'] ?? false),
            'paid_at' => $this->paid_at?->toIso8601String(), 'due_at' => $this->due_at->toIso8601String(), 'payment_reference' => $this->payment_reference, 'failure_code' => $this->failure_code];
    }
}
