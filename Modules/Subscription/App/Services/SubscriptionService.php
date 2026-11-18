<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Subscription\App\Contracts\BillingPaymentAdapterInterface;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Enums\BillingCycle;
use Modules\Subscription\App\Enums\BillingInvoiceStatus;
use Modules\Subscription\App\Enums\SubscriptionStatus;
use Modules\Subscription\App\Models\SubscriptionInvoice;
use Modules\Subscription\App\Models\SubscriptionPlan;
use Modules\Subscription\App\Models\TenantSubscription;
use Modules\Subscription\App\Repositories\SubscriptionRepository;
use Modules\Subscription\App\Support\PackageFeatureCatalog;
use Modules\Tenant\App\Contracts\CommercePolicyInterface;

final readonly class SubscriptionService implements SubscriptionServiceInterface
{
    public function __construct(private SubscriptionRepository $repository, private CommercePolicyInterface $commerce, private BillingPaymentAdapterInterface $payment) {}

    public function plans(bool $public = false, array $filters = [])
    {
        return $this->repository->plans($public, $filters);
    }

    public function createPlan(array $data): SubscriptionPlan
    {
        if (isset($data['feature_keys']) && empty($data['marketplace_enabled'])
            && $data['feature_keys'] !== PackageFeatureCatalog::withoutVendorKeys($data['feature_keys'])) {
            $this->invalid('feature_keys', __('subscription::features.vendor_requires_marketplace'));
        }

        if (! empty($data['is_published']) && empty($data['marketplace_enabled']) && ($data['max_vendors'] ?? null) !== 0) {
            $data['max_vendors'] = 0;
        }

        return DB::transaction(fn () => $this->repository->createPlan($data));
    }

    public function retirePlan(int $id): void
    {
        $this->repository->plan($id)->update(['is_active' => 0]);
    }

    public function featureCatalog(): array
    {
        return PackageFeatureCatalog::definitions();
    }

    public function overview(int $tenantId, bool $includeFeatureAccess = false): array
    {
        if (! $this->repository->tenantExists($tenantId)) {
            throw new ModelNotFoundException;
        }

        $subscription = $this->repository->subscription($tenantId);
        $mode = $this->commerce->mode($tenantId);
        $overview = ['test_payments_available' => app()->environment(['local', 'testing']) && (bool) config('subscription.test_adapter_enabled'), 'subscription' => $subscription, 'usage' => $this->repository->usage($tenantId),
            'legacy_access' => $subscription === null,
            'new_sales_allowed' => app(EntitlementServiceInterface::class)->canStartSales($tenantId),
            'mode' => $mode->value, 'downgrade_blockers' => $this->commerce->downgradeBlockers($tenantId)];

        if ($includeFeatureAccess) {
            $overview['feature_access'] = [
                'mode' => 'enforce',
                'source' => $subscription === null ? 'legacy' : 'plan',
                'features' => app(FeaturePolicyServiceInterface::class)->listPolicies($tenantId),
            ];
        }

        return $overview;
    }

    public function enroll(int $tenantId, int $planId): TenantSubscription
    {
        return DB::transaction(function () use ($tenantId, $planId): TenantSubscription {
            $this->repository->lockTenant($tenantId);
            $existing = $this->repository->subscription($tenantId, true);
            if ($existing !== null) {
                if ((int) $existing->plan_id !== $planId) {
                    $this->invalid('plan_id', 'Use a reviewed change quote for an existing subscription.');
                }

                return $existing;
            }
            $plan = $this->repository->plan($planId, true);
            $this->assertFits($tenantId, $plan);
            $days = max(0, (int) $plan->trial_days);
            $subscription = $this->repository->createSubscription(['tenant_id' => $tenantId, 'plan_id' => $plan->id,
                'status' => SubscriptionStatus::TRIALING->value, 'trial_ends_at' => now()->addDays($days),
                'period_starts_at' => now(), 'period_ends_at' => now()->addDays($days)]);
            if (! $plan->marketplace_enabled) {
                app(TenantSettingServiceInterface::class)->update($tenantId, ['vendor_marketplace_enabled' => false]);
            }
            $this->repository->audit($tenantId, 'enrolled', ['plan_id' => $plan->id, 'version' => $plan->version]);

            return $subscription->load('plan.translations');
        });
    }

    public function quote(int $tenantId, int $planId): array
    {
        return DB::transaction(function () use ($tenantId, $planId): array {
            $this->repository->lockTenant($tenantId);
            $subscription = $this->requireSubscription($tenantId);
            $plan = $this->repository->plan($planId, true);
            $this->assertFits($tenantId, $plan);
            $current = $subscription->plan;
            $currentKeys = $current->effectiveFeatureKeys();
            $targetKeys = $plan->effectiveFeatureKeys();
            $gainedKeys = array_values(array_diff($targetKeys, $currentKeys));
            $removedKeys = array_values(array_diff($currentKeys, $targetKeys));
            $activation = in_array($subscription->status, [SubscriptionStatus::TRIALING, SubscriptionStatus::SUSPENDED, SubscriptionStatus::CANCELLED, SubscriptionStatus::EXPIRED], true);
            if ($subscription->exception_code === 'paid_unprovisioned') {
                $this->invalid('subscription', 'Reconcile the paid provisioning exception first.');
            }
            if (! $activation && $subscription->cancel_at_period_end) {
                $this->invalid('subscription', 'Revoke the scheduled cancellation before requesting a plan change.');
            }
            $billingChange = ! $activation && ($plan->currency_code !== $current->currency_code || $plan->billing_cycle !== $current->billing_cycle);
            if (! $activation && ! $subscription->period_ends_at->isFuture()) {
                $this->invalid('subscription', 'Resolve the current renewal invoice first.');
            }
            $downgrade = $billingChange || (! $activation && ($removedKeys !== [] || bccomp($plan->price, $current->price, 2) < 0 || ($current->marketplace_enabled && ! $plan->marketplace_enabled)));
            foreach (['products', 'vendors', 'staff'] as $resource) {
                $old = $current->getAttribute('max_'.$resource);
                $new = $plan->getAttribute('max_'.$resource);
                if (! $activation && $new !== null && ($old === null || (int) $new < (int) $old)) {
                    $downgrade = true;
                }
            }
            if (! $activation && (int) $plan->id === (int) $current->id) {
                $this->invalid('plan_id', 'This plan version is already active.');
            }
            $starts = $activation ? now() : ($downgrade ? $subscription->period_ends_at->copy() : now());
            $ends = $activation || $downgrade ? $this->cycleEnd($starts, $plan) : $subscription->period_ends_at->copy();
            $subtotal = $plan->price;
            if (! $activation && ! $downgrade) {
                $difference = bcsub($plan->price, $current->price, 2);
                if (bccomp($difference, '0', 2) < 0) {
                    $difference = '0.00';
                }
                $remaining = max(0, $subscription->period_ends_at->getTimestamp() - now()->getTimestamp());
                $duration = max(1, $subscription->period_ends_at->getTimestamp() - $subscription->period_starts_at->getTimestamp());
                $subtotal = bcadd(bcdiv(bcmul($difference, (string) $remaining, 8), (string) $duration, 8), '0.005', 2);
            }
            $snapshot = ['kind' => $activation ? 'activation' : ($downgrade ? 'scheduled' : 'upgrade'), 'plan_id' => $plan->id,
                'base_plan_id' => $current->id, 'base_status' => $subscription->status->value,
                'base_period_end' => $subscription->period_ends_at->toIso8601String(),
                'base_feature_keys' => $currentKeys, 'feature_keys' => $targetKeys,
                'gained_feature_keys' => $gainedKeys, 'removed_feature_keys' => $removedKeys,
                'subscription_period_start' => ($activation || $downgrade ? $starts : $subscription->period_starts_at)->toIso8601String(),
                'period_start' => $starts->toIso8601String(), 'period_end' => $ends->toIso8601String(),
                'currency_code' => $plan->currency_code, 'subtotal' => $subtotal, 'tax_total' => '0.00', 'total' => $subtotal];
            $quote = $this->repository->saveQuote(['reference' => (string) Str::uuid(), 'tenant_id' => $tenantId, 'plan_id' => $plan->id, 'snapshot' => $snapshot, 'expires_at' => now()->addMinutes(15)]);

            return ['quote_id' => $quote->reference, 'expires_at' => $quote->expires_at->toIso8601String(), ...$snapshot];
        });
    }

    public function requestChange(int $tenantId, string $quoteReference, string $idempotencyKey): array
    {
        return DB::transaction(function () use ($tenantId, $quoteReference, $idempotencyKey): array {
            $this->repository->lockTenant($tenantId);
            $quote = $this->repository->quote($tenantId, $quoteReference);
            $existing = $this->repository->changeRequest($tenantId, $idempotencyKey);
            if ($existing !== null) {
                if ((int) $existing->quote_id !== (int) $quote->id) {
                    $this->invalid('idempotency_key', 'This key was already used for another quote.');
                }

                return $existing->result;
            }
            if ($this->repository->quoteConsumed((int) $quote->id)) {
                $this->invalid('quote_id', 'This quote was already confirmed.');
            }
            if ($quote->expires_at->isPast()) {
                $this->invalid('quote_id', 'This quote expired. Request a fresh quote.');
            }
            $subscription = $this->requireSubscription($tenantId);
            $snapshot = $quote->snapshot;
            if ((int) $subscription->plan_id !== (int) $snapshot['base_plan_id'] || $subscription->status->value !== $snapshot['base_status'] || $subscription->period_ends_at->toIso8601String() !== $snapshot['base_period_end']) {
                $this->invalid('quote_id', 'The subscription changed. Review a fresh quote.');
            }
            $plan = $this->repository->plan((int) $quote->plan_id, true);
            $this->assertFits($tenantId, $plan);
            if ($this->repository->openInvoice($tenantId) !== null) {
                $this->invalid('invoice', 'Resolve or void the existing unpaid change invoice first.');
            }
            $invoice = null;
            if ($snapshot['kind'] === 'scheduled') {
                $subscription->update(['pending_plan_id' => $plan->id]);
            } else {
                $invoice = $this->createInvoice($subscription, $plan, $idempotencyKey, $snapshot);
            }
            $result = ['kind' => $snapshot['kind'], 'plan_id' => $plan->id, 'invoice_id' => $invoice?->id, 'effective_at' => $snapshot['period_start'], 'total' => $snapshot['total'], 'currency_code' => $snapshot['currency_code']];
            $result += array_intersect_key($snapshot, array_flip(['feature_keys', 'gained_feature_keys', 'removed_feature_keys']));
            $this->repository->saveChangeRequest(['tenant_id' => $tenantId, 'quote_id' => $quote->id, 'invoice_id' => $invoice?->id, 'idempotency_key' => $idempotencyKey, 'result' => $result]);
            $this->repository->audit($tenantId, 'change_confirmed', $result);

            return $result;
        });
    }

    public function invoices(int $tenantId)
    {
        return $this->repository->invoices($tenantId);
    }

    public function invoice(int $tenantId, int $invoiceId): SubscriptionInvoice
    {
        return $this->repository->invoice($tenantId, $invoiceId);
    }

    public function testPayment(int $tenantId, int $invoiceId, string $eventId, bool $succeeded): SubscriptionInvoice
    {
        return DB::transaction(function () use ($tenantId, $invoiceId, $eventId, $succeeded): SubscriptionInvoice {
            $this->repository->lockTenant($tenantId);
            $invoice = $this->repository->invoice($tenantId, $invoiceId, true);
            $evidence = $this->payment->simulate($invoice, $eventId, $succeeded);
            $event = $this->repository->event('test', $eventId);
            if ($event !== null) {
                if ((int) $event->invoice_id !== $invoiceId || (int) $event->tenant_id !== $tenantId || $event->succeeded !== $succeeded) {
                    $this->invalid('event_id', 'Payment evidence key conflict.');
                }

                return $invoice;
            }
            if ($invoice->status === BillingInvoiceStatus::VOID) {
                $this->invalid('invoice', 'A void invoice cannot accept payment.');
            }
            if ($invoice->status === BillingInvoiceStatus::PAID) {
                return $invoice;
            }
            if ($invoice->period_ends_at->isPast()) {
                $this->invalid('invoice', 'This service period ended. Finance must resolve the stale invoice before a fresh activation quote.');
            }
            $this->repository->createEvent($evidence);
            $subscription = $this->requireSubscription($tenantId);
            if (! $succeeded) {
                $invoice->update(['status' => BillingInvoiceStatus::FAILED->value, 'failure_code' => 'test_declined']);
                if (($invoice->request_snapshot['kind'] ?? '') === 'renewal') {
                    $subscription->update(['status' => SubscriptionStatus::PAST_DUE->value,
                        'grace_ends_at' => $subscription->grace_ends_at ?? now()->addDays((int) $subscription->plan->grace_days)]);
                }
                $this->repository->audit($tenantId, 'test_payment_declined', ['invoice_id' => $invoiceId]);

                return $invoice;
            }
            $invoice->update(['status' => BillingInvoiceStatus::PAID->value, 'paid_at' => now(), 'payment_reference' => 'test:'.$eventId, 'failure_code' => null]);
            $this->applyPaidInvoice($subscription, $invoice);
            $this->repository->audit($tenantId, 'test_payment_paid', ['invoice_id' => $invoiceId, 'event_id' => $eventId]);

            return $invoice;
        });
    }

    public function reconcilePaidInvoice(int $tenantId, int $invoiceId): TenantSubscription
    {
        $result = DB::transaction(function () use ($tenantId, $invoiceId): TenantSubscription {
            $this->repository->lockTenant($tenantId);
            $invoice = $this->repository->invoice($tenantId, $invoiceId, true);
            if ($invoice->status !== BillingInvoiceStatus::PAID) {
                $this->invalid('invoice', 'Only paid invoices can be reconciled.');
            }
            $subscription = $this->requireSubscription($tenantId);
            if ((int) $subscription->exception_invoice_id !== $invoiceId) {
                if ((int) $subscription->plan_id === (int) $invoice->plan_id && $subscription->period_ends_at->equalTo($invoice->period_ends_at)) {
                    return $subscription;
                }
                $this->invalid('invoice', 'This invoice is not the current provisioning exception.');
            }
            $this->applyPaidInvoice($subscription, $invoice);
            $this->repository->audit($tenantId, $subscription->exception_code === 'paid_unprovisioned' ? 'paid_reconciliation_blocked' : 'paid_invoice_reconciled', ['invoice_id' => $invoiceId]);

            return $subscription->fresh('plan.translations');
        });
        if ($result->exception_code === 'paid_unprovisioned') {
            $this->invalid('subscription', 'Provisioning is still blocked by usage or obligations. Payment evidence is preserved.');
        }

        return $result;
    }

    public function voidInvoice(int $tenantId, int $invoiceId, string $reason): SubscriptionInvoice
    {
        return DB::transaction(function () use ($tenantId, $invoiceId, $reason): SubscriptionInvoice {
            $this->repository->lockTenant($tenantId);
            $invoice = $this->repository->invoice($tenantId, $invoiceId, true);
            if ($invoice->status === BillingInvoiceStatus::PAID) {
                $this->invalid('invoice', 'Paid invoices cannot be voided.');
            }
            if (trim($reason) === '') {
                $this->invalid('reason', 'A finance reason is required.');
            }
            if ($invoice->status !== BillingInvoiceStatus::VOID) {
                $invoice->update(['status' => BillingInvoiceStatus::VOID->value]);
                $this->repository->audit($tenantId, 'invoice_voided', ['invoice_id' => $invoiceId, 'reason' => $reason]);
            }

            return $invoice;
        });
    }

    private function applyPaidInvoice(TenantSubscription $subscription, SubscriptionInvoice $invoice): void
    {
        $tenantId = (int) $subscription->tenant_id;
        try {
            $plan = $this->repository->plan((int) $invoice->plan_id);
            $this->assertFits($tenantId, $plan);
            if (! $plan->marketplace_enabled) {
                app(TenantSettingServiceInterface::class)->update($tenantId, ['vendor_marketplace_enabled' => false]);
            }
            $subscription->update(['plan_id' => $plan->id, 'pending_plan_id' => null, 'status' => SubscriptionStatus::ACTIVE->value,
                'period_starts_at' => $invoice->request_snapshot['subscription_period_start'] ?? $invoice->period_starts_at,
                'period_ends_at' => $invoice->period_ends_at, 'grace_ends_at' => null, 'exception_code' => null, 'exception_invoice_id' => null,
                'cancel_at_period_end' => false, 'cancelled_at' => null]);
        } catch (ValidationException) {
            // Captured funds remain recorded even when provisioning is blocked.
            $subscription->update(['exception_code' => 'paid_unprovisioned', 'exception_invoice_id' => $invoice->id]);
            $this->repository->audit($tenantId, 'paid_unprovisioned', ['invoice_id' => $invoice->id]);
        }
    }

    public function cancel(int $tenantId, bool $cancel): TenantSubscription
    {
        return DB::transaction(function () use ($tenantId, $cancel): TenantSubscription {
            $this->repository->lockTenant($tenantId);
            $subscription = $this->requireSubscription($tenantId);
            if (in_array($subscription->status, [SubscriptionStatus::CANCELLED, SubscriptionStatus::EXPIRED], true)) {
                $this->invalid('subscription', 'This subscription has ended.');
            }
            if ((bool) $subscription->cancel_at_period_end === $cancel) {
                return $subscription;
            }
            $subscription->update(['cancel_at_period_end' => $cancel]);
            $this->repository->audit($tenantId, $cancel ? 'cancellation_scheduled' : 'cancellation_revoked', []);

            return $subscription;
        });
    }

    public function cancelScheduledChange(int $tenantId): TenantSubscription
    {
        return DB::transaction(function () use ($tenantId): TenantSubscription {
            $this->repository->lockTenant($tenantId);
            $subscription = $this->requireSubscription($tenantId);
            if ($subscription->pending_plan_id !== null) {
                $subscription->update(['pending_plan_id' => null, 'exception_code' => $subscription->exception_code === 'scheduled_change_blocked' ? null : $subscription->exception_code]);
                $this->repository->audit($tenantId, 'scheduled_change_cancelled', []);
            }

            return $subscription;
        });
    }

    public function processCycle(int $tenantId): void
    {
        DB::transaction(function () use ($tenantId): void {
            $this->repository->lockTenant($tenantId);
            $subscription = $this->repository->subscription($tenantId, true);
            if ($subscription === null || $subscription->period_ends_at->isFuture() || in_array($subscription->status, [SubscriptionStatus::CANCELLED, SubscriptionStatus::EXPIRED, SubscriptionStatus::SUSPENDED], true)) {
                return;
            }
            if ($subscription->exception_code === 'paid_unprovisioned') {
                return;
            }
            if ($subscription->cancel_at_period_end) {
                $subscription->update(['status' => SubscriptionStatus::CANCELLED->value, 'cancelled_at' => now()]);
                $this->repository->audit($tenantId, 'cancelled', []);

                return;
            }
            if ($subscription->status === SubscriptionStatus::PAST_DUE) {
                if ($subscription->grace_ends_at === null || $subscription->grace_ends_at->isPast()) {
                    $subscription->update(['status' => SubscriptionStatus::SUSPENDED->value]);
                    $this->repository->audit($tenantId, 'sales_restricted', []);
                }

                return;
            }
            $plan = $subscription->pending_plan_id ? $this->repository->plan((int) $subscription->pending_plan_id) : $subscription->plan;
            try {
                $this->assertFits($tenantId, $plan);
            } catch (ValidationException) {
                $subscription->update(['exception_code' => 'scheduled_change_blocked']);
                $this->repository->audit($tenantId, 'scheduled_change_blocked', ['plan_id' => $plan->id]);

                return;
            }
            $key = 'renewal:'.$subscription->id.':'.$subscription->period_ends_at->getTimestamp();
            if ($this->repository->invoiceByKey($tenantId, $key) === null && $this->repository->openInvoice($tenantId) === null) {
                $starts = $subscription->period_ends_at->copy();
                $ends = $this->cycleEnd($starts, $plan);
                $invoice = $this->createInvoice($subscription, $plan, $key, ['kind' => 'renewal', 'plan_id' => $plan->id,
                    'subscription_period_start' => $starts->toIso8601String(), 'period_start' => $starts->toIso8601String(),
                    'period_end' => $ends->toIso8601String(), 'subtotal' => $plan->price, 'tax_total' => '0.00', 'total' => $plan->price, 'currency_code' => $plan->currency_code]);
                if ($invoice->status === BillingInvoiceStatus::PAID) {
                    return;
                }
            }
            $subscription->update(['status' => SubscriptionStatus::PAST_DUE->value, 'grace_ends_at' => $subscription->period_ends_at->copy()->addDays((int) $plan->grace_days)]);
            $this->repository->audit($tenantId, 'renewal_due', ['plan_id' => $plan->id]);
        });
    }

    public function dueTenantIds(): array
    {
        return $this->repository->subscriptionsDue();
    }

    private function requireSubscription(int $tenantId): TenantSubscription
    {
        return $this->repository->subscription($tenantId, true) ?? throw new ModelNotFoundException;
    }

    private function cycleEnd($start, SubscriptionPlan $plan)
    {
        return $plan->billing_cycle === BillingCycle::ANNUAL ? $start->copy()->addYearNoOverflow() : $start->copy()->addMonthNoOverflow();
    }

    private function assertFits(int $tenantId, SubscriptionPlan $plan): void
    {
        foreach ($this->repository->usage($tenantId) as $resource => $count) {
            $limit = $plan->getAttribute('max_'.$resource);
            if ($limit !== null && $count > (int) $limit) {
                $this->invalid('max_'.$resource, __('subscription::app.quota-exceeded', ['resource' => $resource, 'limit' => $limit]));
            }
        }
        if (! $plan->marketplace_enabled) {
            $this->commerce->assertModeChange($tenantId, false);
        }
    }

    private function createInvoice(TenantSubscription $subscription, SubscriptionPlan $plan, string $key, array $snapshot): SubscriptionInvoice
    {
        $snapshot += ['feature_keys' => $plan->effectiveFeatureKeys()];
        $planSnapshot = $plan->only(['id', 'slug', 'version', 'price', 'currency_code', 'billing_cycle', 'max_products', 'max_vendors', 'max_staff', 'marketplace_enabled', 'trial_days', 'grace_days']);
        $planSnapshot['feature_keys'] = $snapshot['feature_keys'];
        $invoice = $this->repository->createInvoice(['tenant_id' => $subscription->tenant_id, 'subscription_id' => $subscription->id, 'plan_id' => $plan->id,
            'number' => 'CJ-SUB-'.strtoupper(Str::random(18)), 'idempotency_key' => $key,
            'request_snapshot' => $snapshot, 'plan_snapshot' => $planSnapshot,
            'currency_code' => $snapshot['currency_code'], 'subtotal' => $snapshot['subtotal'], 'tax_total' => $snapshot['tax_total'], 'total' => $snapshot['total'],
            'status' => BillingInvoiceStatus::PENDING->value, 'is_test' => $plan->is_test,
            'period_starts_at' => $snapshot['period_start'], 'period_ends_at' => $snapshot['period_end'], 'due_at' => now()]);
        if (bccomp($invoice->total, '0.00', 2) === 0) {
            $invoice->update(['status' => BillingInvoiceStatus::PAID->value, 'paid_at' => now(), 'payment_reference' => 'no-charge:'.$invoice->id]);
            $this->applyPaidInvoice($subscription, $invoice);
            $this->repository->audit((int) $subscription->tenant_id, 'no_charge_invoice_applied', ['invoice_id' => $invoice->id]);
        }

        return $invoice;
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
