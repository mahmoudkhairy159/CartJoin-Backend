<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Subscription\App\Contracts\BillingPaymentAdapterInterface;
use Modules\Subscription\App\Contracts\MerchantBillingLifecycleWriteInterface;
use Modules\Subscription\App\Contracts\SubscriptionPaymentSessionRepositoryInterface;
use Modules\Subscription\App\Contracts\SubscriptionRepositoryInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Enums\BillingCycle;
use Modules\Subscription\App\Enums\BillingInvoiceStatus;
use Modules\Subscription\App\Enums\SubscriptionStatus;
use Modules\Subscription\App\Exceptions\SubscriptionRuleViolation;
use Modules\Subscription\App\Models\SubscriptionInvoice;
use Modules\Subscription\App\Models\SubscriptionPlan;
use Modules\Subscription\App\Models\TenantSubscription;
use Modules\Subscription\App\Support\BillingEnvironment;
use Modules\Subscription\App\Support\PackageFeatureCatalog;
use Modules\Subscription\App\Support\SubscriptionAccess;
use Modules\Subscription\App\Support\SubscriptionAmounts;
use Modules\Tenant\App\Contracts\CommercePolicyInterface;

final readonly class SubscriptionService implements SubscriptionServiceInterface
{
    private const string INVOICE_EXPIRED = 'invoice_expired';

    private const string INVOICE_SUPERSEDED = 'invoice_superseded';

    public function __construct(
        private SubscriptionPaymentSessionRepositoryInterface $sessions,
        private SubscriptionRepositoryInterface $repository,
        private CommercePolicyInterface $commerce,
        private BillingPaymentAdapterInterface $payment,
        private MerchantBillingLifecycleWriteInterface $lifecycle,
        private ReferenceDataCache $referenceCache,
        private AuditLogServiceInterface $auditLog,
    ) {}

    public function plans(bool $public = false, array $filters = [])
    {
        return $this->repository->plans($public, $filters);
    }

    public function planPage(bool $acquirable, array $filters, int $page, int $perPage): LengthAwarePaginator
    {
        return $this->repository->planPage($acquirable, $filters, $page, $perPage);
    }

    public function publicPlanCatalog(array $filters, int $page, int $perPage): LengthAwarePaginator
    {
        $load = fn (): LengthAwarePaginator => $this->repository->publicPlanCatalog($filters, $page, $perPage);
        if ($page !== 1 || $perPage !== 20 || array_diff_key($filters, ['marketplace_enabled' => true]) !== []) {
            return $load();
        }

        return $this->referenceCache->remember(
            'public-plans',
            null,
            json_encode([BillingEnvironment::testPaymentsAvailable(), $filters, $page, $perPage], JSON_THROW_ON_ERROR),
            $load,
        );
    }

    public function publicPlanFamilies(array $filters, int $page, int $perPage): LengthAwarePaginator
    {
        return $this->repository->publicPlanFamilies($filters, $page, $perPage);
    }

    public function createPlan(array $data): SubscriptionPlan
    {
        $this->validatePlanTerms($data);

        return DB::transaction(function () use ($data): SubscriptionPlan {
            [$plan, $retired] = $this->repository->createPlan($data);
            $this->auditPlanFeatures($plan, 'subscription.plan.created');
            foreach ($retired as $superseded) {
                $this->auditPlanFeatures($superseded, 'subscription.plan.retired', $plan->getKey());
            }

            return $plan;
        });
    }

    private function validatePlanTerms(array &$data): void
    {
        if (app()->isProduction() && ($data['is_active'] ?? false) && ($data['is_published'] ?? false)
            && ! ($data['is_test'] ?? true) && bccomp((string) $data['price'], '0', 2) > 0
            && ! BillingEnvironment::livePaymentsAvailable($data['currency_code'])) {
            $this->invalid('currency_code', __('subscription::billing.live_unavailable'));
        }
        if (isset($data['feature_keys']) && empty($data['marketplace_enabled'])
            && $data['feature_keys'] !== PackageFeatureCatalog::withoutVendorKeys($data['feature_keys'])) {
            $this->invalid('feature_keys', __('subscription::features.vendor_requires_marketplace'));
        }

        if (! empty($data['is_published']) && empty($data['marketplace_enabled']) && ($data['max_vendors'] ?? null) !== 0) {
            $data['max_vendors'] = 0;
        }

    }

    public function planPreview(int $id): SubscriptionPlan
    {
        return $this->repository->plan($id);
    }

    public function editDraft(int $id, array $data): SubscriptionPlan
    {
        $data['is_published'] = false;
        $this->validatePlanTerms($data);

        return DB::transaction(function () use ($id, $data): SubscriptionPlan {
            $plan = $this->repository->editDraft($id, $data);
            $this->auditPlanFeatures($plan, 'subscription.plan.draft_edited');

            return $plan;
        });
    }

    public function publishDraft(int $id, int $revision): SubscriptionPlan
    {
        return DB::transaction(function () use ($id, $revision): SubscriptionPlan {
            [$plan, $retired] = $this->repository->publishDraft($id, $revision, function (array $data): void {
                $data['is_active'] = $data['is_published'] = true;
                $this->validatePlanTerms($data);
            });
            $this->auditPlanFeatures($plan, 'subscription.plan.published');
            foreach ($retired as $superseded) {
                $this->auditPlanFeatures($superseded, 'subscription.plan.retired', $plan->getKey());
            }

            return $plan;
        }, 3);
    }

    public function retirePlan(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $plan = $this->repository->plan($id, lock: true);
            if ($plan->is_active) {
                $this->repository->retirePlan($plan);
                $this->auditPlanFeatures($plan, 'subscription.plan.retired');
            }
        });
    }

    private function auditPlanFeatures(SubscriptionPlan $plan, string $event, ?int $supersededBy = null): void
    {
        $actor = Auth::guard('admin-api')->user();
        $this->auditLog->recordTransactional(null, $event, $plan, [
            'slug' => $plan->slug,
            'version' => $plan->version,
            'is_test' => $plan->is_test,
            'is_published' => $plan->is_published,
            'feature_keys' => $plan->effectiveFeatureKeys(),
        ] + ($supersededBy === null ? [] : ['superseded_by_id' => $supersededBy]), $actor instanceof Model ? $actor : null);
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
        $service = SubscriptionAccess::describe($subscription, $this->repository->tenantActive($tenantId), now());
        $mode = $this->commerce->mode($tenantId);
        $ordersUsed = $this->repository->orderUsage($tenantId, $subscription?->getRawOriginal('period_starts_at'));
        $ordersLimit = $subscription?->plan->max_orders;
        $overview = ['test_payments_available' => BillingEnvironment::testPaymentsAvailable(), 'subscription' => $subscription,
            'usage' => $this->repository->usage($tenantId) + ['orders' => $ordersUsed],
            'quotas' => ['orders' => ['used' => $ordersUsed, 'limit' => $ordersLimit, 'remaining' => $ordersLimit === null ? null : max(0, $ordersLimit - $ordersUsed)]],
            'legacy_access' => $subscription === null,
            'new_sales_allowed' => $service['new_sales_allowed'], 'service_access' => $service,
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
                    $this->invalid('plan_id', __('subscription::billing.reviewed_quote_required'));
                }

                return $existing;
            }
            $plan = $this->repository->planForAcquisition($planId);
            $this->assertFits($tenantId, $plan);
            $days = max(0, (int) $plan->trial_days);
            $starts = now()->startOfSecond();
            $ends = $starts->copy()->addDays($days);
            $subscription = $this->repository->createSubscription(['tenant_id' => $tenantId, 'plan_id' => $plan->id,
                'status' => $days > 0 ? SubscriptionStatus::TRIALING : SubscriptionStatus::EXPIRED,
                'trial_ends_at' => $days > 0 ? $ends : null, 'period_starts_at' => $starts, 'period_ends_at' => $ends]);
            if (! $plan->marketplace_enabled) {
                app(TenantSettingServiceInterface::class)->update($tenantId, ['vendor_marketplace_enabled' => false]);
            }
            $this->repository->audit($tenantId, 'enrolled', [
                'subscription_id' => $subscription->id, 'plan_id' => $plan->id, 'version' => $plan->version,
                'trial_started' => $days > 0, 'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
                'period_end' => $ends->toIso8601String(),
            ]);

            $this->lifecycle->enrolled($subscription);

            return $subscription;
        });
    }

    public function quote(int $tenantId, int $planId): array
    {
        return DB::transaction(function () use ($tenantId, $planId): array {
            $this->repository->lockTenant($tenantId);
            $subscription = $this->requireSubscription($tenantId);
            $plan = $this->repository->planForAcquisition($planId);
            $this->assertFits($tenantId, $plan);
            $current = $subscription->plan;
            $currentKeys = $current->effectiveFeatureKeys();
            $targetKeys = $plan->effectiveFeatureKeys();
            $gainedKeys = array_values(array_diff($targetKeys, $currentKeys));
            $removedKeys = array_values(array_diff($currentKeys, $targetKeys));
            if ($subscription->prepaid_invoice_id !== null) {
                $this->invalid('subscription', __('subscription::billing.prepaid_renewal'));
            }
            $activation = $this->requiresActivation($subscription);
            if ($subscription->exception_code === 'paid_unprovisioned') {
                $this->invalid('subscription', __('subscription::billing.reconcile_provisioning_first'), 'reconciliation_required');
            }
            if (! $activation && $subscription->cancel_at_period_end) {
                $this->invalid('subscription', __('subscription::billing.revoke_cancellation_first'), 'cancellation_scheduled');
            }
            if ($subscription->pending_plan_id !== null && (! $activation || (int) $subscription->pending_plan_id !== $planId)) {
                $this->invalid('subscription', __('subscription::lifecycle.resolve_scheduled_change'), 'scheduled_change_pending');
            }
            $billingChange = ! $activation && ($plan->currency_code !== $current->currency_code || $plan->billing_cycle !== $current->billing_cycle);
            if (! $activation && ! $subscription->period_ends_at->isFuture()) {
                $this->invalid('subscription', __('subscription::billing.resolve_renewal_first'), 'renewal_required');
            }
            $downgrade = $billingChange || (! $activation && ($removedKeys !== [] || bccomp($plan->price, $current->price, 2) < 0 || ($current->marketplace_enabled && ! $plan->marketplace_enabled)));
            foreach (['products', 'vendors', 'staff', 'branches', 'orders'] as $resource) {
                $old = $current->getAttribute('max_'.$resource);
                $new = $plan->getAttribute('max_'.$resource);
                if (! $activation && $new !== null && ($old === null || (int) $new < (int) $old)) {
                    $downgrade = true;
                }
            }
            if (! $activation && (int) $plan->id === (int) $current->id) {
                $this->invalid('plan_id', __('subscription::billing.plan_already_active'));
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
                ...$this->termsSnapshot($subscription),
                'base_feature_keys' => $currentKeys, 'feature_keys' => $targetKeys,
                'gained_feature_keys' => $gainedKeys, 'removed_feature_keys' => $removedKeys,
                'subscription_period_start' => ($activation || $downgrade ? $starts : $subscription->period_starts_at)->toIso8601String(),
                'period_start' => $starts->toIso8601String(), 'period_end' => $ends->toIso8601String(),
                'currency_code' => $plan->currency_code, ...SubscriptionAmounts::calculate($subtotal, $plan->is_test),
                'live_payment_available' => ! $plan->is_test && BillingEnvironment::livePaymentsAvailable($plan->currency_code)];
            if ($activation) {
                $snapshot['period_starts_on_settlement'] = true;
            }
            if (! $plan->is_test && ! $downgrade) {
                $snapshot['payment_deadline'] = now()->addMinutes(15)->min($ends)->toIso8601String();
            }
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
                    $this->invalid('idempotency_key', __('subscription::billing.quote_key_reused'));
                }

                return $existing->result;
            }
            if (str_starts_with(strtolower($idempotencyKey), 'renewal:')) {
                $this->invalid('idempotency_key', __('subscription::lifecycle.reserved_idempotency_key'));
            }
            if ($this->repository->quoteConsumed((int) $quote->id)) {
                $this->invalid('quote_id', __('subscription::billing.quote_already_confirmed'));
            }
            if ($quote->expires_at->lte(now())) {
                $this->invalid('quote_id', __('subscription::billing.quote_expired'), 'quote_expired');
            }
            $subscription = $this->requireSubscription($tenantId);
            $snapshot = $quote->snapshot;
            if ($subscription->exception_code === 'paid_unprovisioned') {
                $this->invalid('subscription', __('subscription::billing.reconcile_provisioning_first'), 'reconciliation_required');
            }
            if ($subscription->prepaid_invoice_id !== null || ! $this->matchesQuoteTerms($subscription, $snapshot)) {
                $this->invalid('quote_id', __('subscription::billing.quote_outdated'), 'quote_stale');
            }
            $plan = $this->repository->planForAcquisition((int) $quote->plan_id);
            $this->assertFits($tenantId, $plan);
            if ($this->releaseStaleInvoices($subscription, $quote->reference) !== null) {
                $this->invalid('invoice', __('subscription::billing.resolve_change_invoice_first'), 'pending_invoice');
            }
            $invoice = null;
            if ($snapshot['kind'] === 'scheduled') {
                $this->repository->saveTerms($subscription, ['pending_plan_id' => $plan->id, 'terms_revision' => $subscription->terms_revision + 1]);
            } else {
                // Older valid quotes gain a binding when first accepted.
                $snapshot = array_replace($snapshot, $this->termsSnapshot($subscription));
                $invoice = $this->createInvoice($subscription, $plan, $idempotencyKey, $snapshot);
            }
            $result = ['kind' => $snapshot['kind'], 'plan_id' => $plan->id, 'invoice_id' => $invoice?->id, 'effective_at' => $snapshot['period_start'], 'total' => $snapshot['total'], 'currency_code' => $snapshot['currency_code']];
            $result += array_intersect_key($snapshot, array_flip(['feature_keys', 'gained_feature_keys', 'removed_feature_keys']));
            $this->repository->saveChangeRequest(['tenant_id' => $tenantId, 'quote_id' => $quote->id, 'invoice_id' => $invoice?->id, 'idempotency_key' => $idempotencyKey, 'result' => $result]);
            $this->repository->audit($tenantId, 'change_confirmed', [
                ...$result, 'subscription_id' => $subscription->id, 'quote_id' => $quote->reference,
                'period_end' => $snapshot['base_period_end'],
            ]);

            return $result;
        });
    }

    public function earlyRenewal(int $tenantId): SubscriptionInvoice
    {
        return DB::transaction(function () use ($tenantId): SubscriptionInvoice {
            $this->repository->lockTenant($tenantId);
            $subscription = $this->requireSubscription($tenantId);
            if (! $this->repository->tenantActive($tenantId) || $subscription->status !== SubscriptionStatus::ACTIVE
                || $subscription->cancel_at_period_end || $subscription->exception_code === 'paid_unprovisioned' || $subscription->period_ends_at->isPast()
                || $subscription->period_ends_at->gt(now()->addDays(7))) {
                $this->invalid('subscription', __('subscription::billing.early_renewal_unavailable'));
            }
            if ($subscription->prepaid_invoice_id !== null) {
                return $this->repository->invoice($tenantId, (int) $subscription->prepaid_invoice_id);
            }
            $this->prepareRenewal($subscription, ['subscription_id' => $subscription->id, 'plan_id' => $subscription->plan_id,
                'period_end' => $subscription->period_ends_at->toIso8601String()]);
            [, $invoice] = $this->renewalInvoice($subscription);
            if ($invoice === null || $invoice->status === BillingInvoiceStatus::VOID) {
                $this->invalid('subscription', __('subscription::billing.early_renewal_unavailable'));
            }

            return $invoice;
        }, 3);
    }

    public function invoices(int $tenantId, int $perPage = 20)
    {
        return $this->repository->invoices($tenantId, $perPage);
    }

    public function paymentReturn(int $tenantId, string $reference): SubscriptionInvoice
    {
        $session = $this->sessions->findByPublicId($tenantId, $reference);

        return $this->invoice($tenantId, (int) $session->invoice_id);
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
                if (in_array($invoice->failure_code, [self::INVOICE_EXPIRED, self::INVOICE_SUPERSEDED], true)) {
                    $this->invalid('invoice', __('subscription::billing.invoice_stale'), 'invoice_stale');
                }
                $this->invalid('invoice', 'A void invoice cannot accept payment.');
            }
            if ($invoice->status === BillingInvoiceStatus::PAID) {
                return $invoice;
            }
            if ($this->hasCapturedPayment($invoice)) {
                $this->invalid('invoice', __('subscription::billing.reconcile_provisioning_first'), 'reconciliation_required');
            }
            if ($invoice->period_ends_at->lte(now())) {
                $this->invalid('invoice', __('subscription::billing.invoice_stale'), 'invoice_stale');
            }
            $this->repository->createEvent($evidence);
            $subscription = $this->requireSubscription($tenantId);
            if (! $succeeded) {
                $this->repository->saveInvoiceStatus($invoice, ['status' => BillingInvoiceStatus::FAILED->value, 'failure_code' => 'test_declined']);
                $this->lifecycle->paymentObserved($subscription, $invoice, false, true, $eventId);
                $this->repository->audit($tenantId, 'test_payment_declined', ['invoice_id' => $invoiceId]);

                return $invoice;
            }
            $this->repository->saveInvoiceStatus($invoice, ['status' => BillingInvoiceStatus::PAID->value, 'paid_at' => now(), 'payment_reference' => 'test:'.$eventId, 'failure_code' => null]);
            $this->lifecycle->paymentObserved($subscription, $invoice, true, true, $eventId);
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
            if (! $this->repository->tenantActive($tenantId)) {
                $this->invalid('subscription', __('subscription::billing.invoice_stale'));
            }
            if ((int) $subscription->exception_invoice_id !== $invoiceId) {
                if ((int) $subscription->plan_id === (int) $invoice->plan_id && $subscription->period_ends_at->equalTo($this->invoiceServiceEnd($invoice, $subscription->plan))) {
                    return $subscription;
                }
                $this->invalid('invoice', 'This invoice is not the current provisioning exception.');
            }
            $this->applyPaidInvoice($subscription, $invoice, true);
            $this->repository->audit($tenantId, $subscription->exception_code === 'paid_unprovisioned' ? 'paid_reconciliation_blocked' : 'paid_invoice_reconciled', ['invoice_id' => $invoiceId]);

            return $this->repository->refreshedTerms($subscription);
        });
        if ($result->exception_code === 'paid_unprovisioned') {
            $this->invalid('subscription', 'Provisioning is still blocked by usage or obligations. Payment evidence is preserved.');
        }

        return $result;
    }

    public function canCollectInvoice(int $tenantId, SubscriptionInvoice $invoice): bool
    {
        $subscription = $this->repository->subscription($tenantId);
        $deadline = $invoice->request_snapshot['payment_deadline'] ?? null;

        return $subscription !== null && $subscription->exception_code !== 'paid_unprovisioned'
            && $this->repository->tenantActive($tenantId) && ($deadline === null || now()->lt($deadline)) && (int) $invoice->tenant_id === $tenantId
            && in_array($invoice->status, [BillingInvoiceStatus::PENDING, BillingInvoiceStatus::FAILED], true)
            && $invoice->period_ends_at->isFuture() && $this->matchesInvoiceTerms($subscription, $invoice)
            && (! $subscription->cancel_at_period_end || $subscription->period_ends_at->isFuture());
    }

    public function recordVerifiedPaymobPayment(int $tenantId, int $invoiceId, string $eventId, string $currency, string $amount, bool $succeeded, bool $withinPaymentWindow = true, ?string $capturedAt = null): void
    {
        DB::transaction(function () use ($tenantId, $invoiceId, $eventId, $currency, $amount, $succeeded, $withinPaymentWindow, $capturedAt): void {
            $this->repository->lockTenant($tenantId);
            $invoice = $this->repository->invoice($tenantId, $invoiceId, true);
            if ($invoice->is_test || $invoice->currency_code !== $currency || bccomp($invoice->total, $amount, 2) !== 0) {
                $this->repository->audit($tenantId, 'live_payment_amount_or_currency_mismatch', ['invoice_id' => $invoiceId, 'event_id' => $eventId]);

                return;
            }

            $previous = $this->repository->event('paymob', $eventId);
            if ($previous !== null) {
                if ((int) $previous->invoice_id !== $invoiceId || $previous->succeeded !== $succeeded) {
                    $this->repository->audit($tenantId, 'live_payment_evidence_conflict', ['invoice_id' => $invoiceId, 'event_id' => $eventId]);
                }

                return;
            }

            $this->repository->createEvent(['tenant_id' => $tenantId, 'invoice_id' => $invoiceId, 'provider' => 'paymob',
                'event_id' => $eventId, 'currency_code' => $currency, 'amount' => $amount, 'succeeded' => $succeeded]);
            $subscription = $this->requireSubscription($tenantId);
            if ($invoice->status === BillingInvoiceStatus::PAID || $invoice->status === BillingInvoiceStatus::VOID) {
                if ($succeeded) {
                    $this->repository->audit($tenantId, 'live_payment_requires_review', ['invoice_id' => $invoiceId, 'event_id' => $eventId,
                        'invoice_status' => $invoice->status->value]);
                }

                return;
            }

            if (! $succeeded) {
                $this->repository->saveInvoiceStatus($invoice, ['status' => BillingInvoiceStatus::FAILED, 'failure_code' => 'paymob_declined']);
                $this->lifecycle->paymentObserved($subscription, $invoice, false, false, $eventId);
                $this->repository->audit($tenantId, 'live_payment_declined', ['invoice_id' => $invoiceId, 'event_id' => $eventId]);

                return;
            }

            $this->repository->saveInvoiceStatus($invoice, ['status' => BillingInvoiceStatus::PAID, 'paid_at' => $capturedAt ?? now(), 'payment_reference' => 'paymob:'.$eventId, 'failure_code' => null]);
            $this->lifecycle->paymentObserved($subscription, $invoice, true, false, $eventId);
            if ($withinPaymentWindow && $this->repository->tenantActive($tenantId)) {
                $this->applyPaidInvoice($subscription, $invoice);
            } else {
                $this->repository->saveTerms($subscription, ['exception_code' => 'paid_unprovisioned', 'exception_invoice_id' => $invoice->id]);
                $this->lifecycle->provisioningBlocked($subscription, $invoice);
                $this->repository->audit($tenantId, 'paid_unprovisioned', [
                    'invoice_id' => $invoice->id, 'plan_id' => $invoice->plan_id,
                    'reason' => $withinPaymentWindow ? 'tenant_on_hold' : 'outside_payment_window',
                ]);
            }
            $this->repository->audit($tenantId, 'live_payment_paid', ['invoice_id' => $invoiceId, 'event_id' => $eventId]);
        }, 3);
    }

    public function voidInvoice(int $tenantId, int $invoiceId, string $reason): SubscriptionInvoice
    {
        return DB::transaction(function () use ($tenantId, $invoiceId, $reason): SubscriptionInvoice {
            $this->repository->lockTenant($tenantId);
            $invoice = $this->repository->invoice($tenantId, $invoiceId, true);
            if ($invoice->status === BillingInvoiceStatus::PAID || $this->hasCapturedPayment($invoice)) {
                $this->invalid('invoice', 'Paid invoices cannot be voided.');
            }
            if ($this->repository->hasUnresolvedProviderSession($tenantId, $invoiceId)) {
                $this->invalid('invoice', __('subscription::billing.live_review'));
            }
            if (trim($reason) === '') {
                $this->invalid('reason', 'A finance reason is required.');
            }
            if ($invoice->status !== BillingInvoiceStatus::VOID) {
                $this->repository->saveInvoiceStatus($invoice, ['status' => BillingInvoiceStatus::VOID->value]);
                $this->lifecycle->invoiceVoided($this->requireSubscription($tenantId), $invoice);
                $this->repository->audit($tenantId, 'invoice_voided', ['invoice_id' => $invoiceId, 'reason' => $reason]);
            }

            return $invoice;
        });
    }

    private function applyPaidInvoice(TenantSubscription $subscription, SubscriptionInvoice $invoice, bool $reconciling = false): void
    {
        $tenantId = (int) $subscription->tenant_id;
        try {
            $plan = $this->repository->plan((int) $invoice->plan_id);
            $end = $this->invoiceServiceEnd($invoice, $plan);
            if (! $this->matchesInvoiceTerms($subscription, $invoice, $reconciling) || $end->lte(now())) {
                $this->invalid('invoice', __('subscription::lifecycle.payment_terms_changed'), 'payment_terms_changed');
            }
            $packs = $invoice->request_snapshot['capacity_packs'] ?? $subscription->capacity_packs ?? [];
            $this->assertFits($tenantId, $plan, $packs);
            $tenantActive = $this->repository->tenantActive($tenantId);
            $before = SubscriptionAccess::describe($subscription, $tenantActive, now());
            if (! $plan->marketplace_enabled) {
                app(TenantSettingServiceInterface::class)->update($tenantId, ['vendor_marketplace_enabled' => false]);
            }
            $start = ($invoice->request_snapshot['period_starts_on_settlement'] ?? false)
                ? $invoice->paid_at
                : ($invoice->request_snapshot['subscription_period_start'] ?? $invoice->period_starts_at);
            if (($invoice->request_snapshot['kind'] ?? null) === 'renewal' && $invoice->period_starts_at->isFuture()) {
                $this->repository->saveTerms($subscription, ['prepaid_invoice_id' => $invoice->id, 'exception_code' => null, 'exception_invoice_id' => null]);

                return;
            }
            $previousPlanId = (int) $subscription->plan_id;
            $anchor = Carbon::parse($start);
            $resetAnchor = ($invoice->request_snapshot['kind'] ?? null) === 'activation'
                || $plan->billing_cycle !== $subscription->plan->billing_cycle;
            $anchorDay = $resetAnchor ? $anchor->day : ($subscription->billing_anchor_day ?? $subscription->period_starts_at->day);
            $anchorMonth = $resetAnchor ? $anchor->month : ($subscription->billing_anchor_month ?? $subscription->period_starts_at->month);
            $this->repository->saveTerms($subscription, ['plan_id' => $plan->id, 'pending_plan_id' => null, 'status' => SubscriptionStatus::ACTIVE->value,
                'period_starts_at' => $start, 'period_ends_at' => $end, 'grace_ends_at' => null,
                'billing_anchor_day' => $anchorDay, 'billing_anchor_month' => $anchorMonth,
                'capacity_packs' => $packs, 'pending_capacity_packs' => ($invoice->request_snapshot['kind'] ?? null) === 'renewal'
                    ? null : $subscription->pending_capacity_packs,
                'paid_grace_ends_at' => $end->copy()->addDays((int) $plan->grace_days), 'exception_code' => null, 'exception_invoice_id' => null,
                'cancel_at_period_end' => false, 'cancelled_at' => null, 'cancellation_scheduled_at' => null, 'prepaid_invoice_id' => null, 'terms_revision' => $subscription->terms_revision + 1]);
            $this->lifecycle->termApplied($subscription, $invoice, ! $before['new_sales_allowed'] && $tenantActive);
            $details = ['subscription_id' => $subscription->id, 'invoice_id' => $invoice->id, 'plan_id' => $plan->id, 'period_end' => $end->toIso8601String()];
            if ($previousPlanId !== (int) $plan->id || ($invoice->request_snapshot['kind'] ?? null) === 'activation') {
                $this->repository->audit($tenantId, 'plan_applied', $details);
            }
            if (! $before['new_sales_allowed'] && $tenantActive) {
                $this->repository->audit($tenantId, 'access_restored', $details);
            }
        } catch (ValidationException $exception) {
            // Captured funds remain recorded even when provisioning is blocked.
            $alreadyRecorded = $subscription->exception_code === 'paid_unprovisioned' && (int) $subscription->exception_invoice_id === (int) $invoice->id;
            $this->repository->saveTerms($subscription, ['exception_code' => 'paid_unprovisioned', 'exception_invoice_id' => $invoice->id]);
            $this->lifecycle->provisioningBlocked($subscription, $invoice);
            if (! $alreadyRecorded) {
                $this->repository->audit($tenantId, 'paid_unprovisioned', [
                    'invoice_id' => $invoice->id, 'plan_id' => $invoice->plan_id,
                    'reason' => $exception->errors()['code'] ?? 'provisioning_blocked',
                ]);
            }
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
            if ($cancel && $subscription->prepaid_invoice_id !== null) {
                $this->invalid('subscription', __('subscription::billing.prepaid_renewal'));
            }
            if (! $cancel && $subscription->cancel_at_period_end && $subscription->period_ends_at->lte(now())
                && ($subscription->cancellation_scheduled_at === null || $subscription->cancellation_scheduled_at->lt($subscription->period_ends_at))) {
                $this->invalid('subscription', 'The scheduled cancellation is already effective.');
            }
            if ((bool) $subscription->cancel_at_period_end === $cancel) {
                return $subscription;
            }
            $this->repository->saveTerms($subscription, ['cancel_at_period_end' => $cancel, 'cancellation_scheduled_at' => $cancel ? now() : null, 'terms_revision' => $subscription->terms_revision + 1]);
            $this->lifecycle->cancellationIntent($subscription, $cancel);
            $this->repository->audit($tenantId, $cancel ? 'cancellation_scheduled' : 'cancellation_revoked', []);

            return $subscription;
        });
    }

    public function cancelScheduledChange(int $tenantId): TenantSubscription
    {
        return DB::transaction(function () use ($tenantId): TenantSubscription {
            $this->repository->lockTenant($tenantId);
            $subscription = $this->requireSubscription($tenantId);
            if ($subscription->prepaid_invoice_id !== null) {
                $this->invalid('subscription', __('subscription::billing.prepaid_renewal'));
            }
            if ($subscription->pending_plan_id !== null) {
                $this->repository->saveTerms($subscription, ['pending_plan_id' => null, 'terms_revision' => $subscription->terms_revision + 1,
                    'exception_code' => $subscription->exception_code === 'scheduled_change_blocked' && $subscription->status === SubscriptionStatus::SUSPENDED
                        ? 'renewal_invoice_blocked' : ($subscription->exception_code === 'scheduled_change_blocked' ? null : $subscription->exception_code)]);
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
            if ($subscription === null || ! $this->repository->tenantActive($tenantId)
                || in_array($subscription->status, [SubscriptionStatus::CANCELLED, SubscriptionStatus::EXPIRED], true)) {
                return;
            }
            $trial = SubscriptionAccess::isUnconvertedTrial($subscription);
            $deadline = $trial ? SubscriptionAccess::trialDeadline($subscription) : $subscription->period_ends_at;
            if ($deadline->gt(now())) {
                return;
            }
            $details = [
                'subscription_id' => $subscription->id, 'plan_id' => $subscription->plan_id,
                'period_end' => $subscription->period_ends_at->toIso8601String(),
                'grace_ends_at' => $subscription->paid_grace_ends_at?->toIso8601String(),
            ];
            if ($subscription->cancel_at_period_end) {
                $this->repository->saveTerms($subscription, ['status' => SubscriptionStatus::CANCELLED, 'cancelled_at' => $deadline]);
                $this->repository->audit($tenantId, 'cancelled', $details);

                return;
            }
            if ($trial) {
                $this->repository->saveTerms($subscription, ['status' => SubscriptionStatus::EXPIRED, 'grace_ends_at' => null]);
                if ($deadline->gt($subscription->period_starts_at)) {
                    $this->repository->audit($tenantId, 'trial_expired', $details + ['trial_ends_at' => $deadline->toIso8601String()]);
                }

                return;
            }
            if ($subscription->prepaid_invoice_id !== null) {
                $this->applyPaidInvoice($subscription, $this->repository->invoice($tenantId, (int) $subscription->prepaid_invoice_id, true));

                return;
            }
            if ($subscription->exception_code !== 'paid_unprovisioned') {
                $this->prepareRenewal($subscription, $details);
            }
            $grace = $subscription->paid_grace_ends_at;
            if ($subscription->status !== SubscriptionStatus::SUSPENDED && $grace !== null && $grace->lte(now())) {
                $this->repository->saveTerms($subscription, ['status' => SubscriptionStatus::SUSPENDED, 'grace_ends_at' => $grace]);
                $this->repository->audit($tenantId, 'sales_restricted', $details);
            }
        }, 3);
    }

    private function prepareRenewal(TenantSubscription $subscription, array $details): void
    {
        $tenantId = (int) $subscription->tenant_id;
        $plan = $subscription->pendingPlan ?? $subscription->plan;
        $packs = $subscription->pending_capacity_packs ?? $subscription->capacity_packs ?? [];
        $starts = $subscription->period_ends_at;
        $ends = $this->nextRenewalEnd($subscription, $plan);
        $open = $this->releaseStaleInvoices($subscription);
        [$key, $existing] = $this->renewalInvoice($subscription);
        // A finance void or an ended renewal period requires a newly reviewed activation.
        if ($existing?->status === BillingInvoiceStatus::VOID || $ends->lte(now())) {
            return;
        }
        if (($open?->request_snapshot['kind'] ?? null) === 'activation' && $this->matchesInvoiceTerms($subscription, $open)) {
            return;
        }
        $blocker = $this->renewalBlockingInvoice($subscription, $open, $existing);
        if ($blocker !== null) {
            $this->recordRenewalBlock($subscription, 'renewal_invoice_blocked', $details + ['invoice_id' => $blocker->id]);

            return;
        }
        if ($existing !== null) {
            $this->markRenewalDue($subscription, $existing, $details);

            return;
        }

        try {
            $this->assertFits($tenantId, $plan, $packs);
        } catch (ValidationException) {
            $this->recordRenewalBlock($subscription, 'scheduled_change_blocked', array_replace($details, ['plan_id' => $plan->id]));

            return;
        }
        $invoice = $this->createInvoice($subscription, $plan, $key, [
            'kind' => 'renewal', 'plan_id' => $plan->id, ...$this->termsSnapshot($subscription),
            'subscription_period_start' => $starts->toIso8601String(), 'period_start' => $starts->toIso8601String(),
            'period_end' => $ends->toIso8601String(), 'capacity_packs' => $packs,
            ...SubscriptionAmounts::calculate(SubscriptionCapacityPacks::price($plan, $packs), $plan->is_test),
            'currency_code' => $plan->currency_code,
        ]);
        $this->markRenewalDue($subscription, $invoice, $details, issued: true);
    }

    private function markRenewalDue(TenantSubscription $subscription, SubscriptionInvoice $invoice, array $details, bool $issued = false): void
    {
        if (in_array($invoice->status, [BillingInvoiceStatus::PENDING, BillingInvoiceStatus::FAILED], true)
            && $invoice->period_starts_at->lte(now()) && ($issued || $subscription->status === SubscriptionStatus::ACTIVE)) {
            $this->repository->saveTerms($subscription, ['status' => $subscription->status === SubscriptionStatus::SUSPENDED ? SubscriptionStatus::SUSPENDED : SubscriptionStatus::PAST_DUE,
                'grace_ends_at' => $subscription->paid_grace_ends_at, 'exception_code' => null]);
            $this->repository->audit((int) $subscription->tenant_id, 'renewal_due', array_replace($details, ['invoice_id' => $invoice->id, 'plan_id' => $invoice->plan_id]));
        }
    }

    /** @return array{string, ?SubscriptionInvoice} */
    private function renewalInvoice(TenantSubscription $subscription): array
    {
        $tenantId = (int) $subscription->tenant_id;
        $key = 'renewal:'.$subscription->id.':'.$subscription->period_ends_at->getTimestamp();
        $invoice = $this->repository->invoiceByKey($tenantId, $key);
        if ($invoice?->status === BillingInvoiceStatus::VOID && $invoice->failure_code === self::INVOICE_SUPERSEDED) {
            $key .= ':'.$subscription->terms_revision;
            $invoice = $this->repository->invoiceByKey($tenantId, $key);
        }

        return [$key, $invoice];
    }

    private function releaseStaleInvoices(TenantSubscription $subscription, ?string $replacementQuote = null): ?SubscriptionInvoice
    {
        $tenantId = (int) $subscription->tenant_id;
        $blocking = null;
        foreach ($this->repository->openInvoices($tenantId, lock: true) as $invoice) {
            $reason = $this->staleInvoiceReason($subscription, $invoice);
            if ($reason === null || $this->hasCapturedPayment($invoice)
                || $this->repository->hasUnresolvedProviderSession($tenantId, (int) $invoice->id)) {
                $blocking ??= $invoice;

                continue;
            }

            $this->repository->saveInvoiceStatus($invoice, ['status' => BillingInvoiceStatus::VOID->value, 'failure_code' => $reason]);
            $this->lifecycle->invoiceVoided($subscription, $invoice);
            $this->repository->audit($tenantId, 'invoice_voided', [
                'invoice_id' => $invoice->id, 'subscription_id' => $subscription->id, 'reason' => $reason,
                'period_end' => $invoice->period_ends_at->toIso8601String(), 'replacement_quote_id' => $replacementQuote,
            ]);
        }

        return $blocking;
    }

    private function staleInvoiceReason(TenantSubscription $subscription, SubscriptionInvoice $invoice): ?string
    {
        if ($invoice->period_ends_at->lte(now())) {
            return self::INVOICE_EXPIRED;
        }

        if (! $invoice->is_test) {
            $deadline = $invoice->request_snapshot['payment_deadline'] ?? null;
            if ($deadline !== null && now()->gte($deadline)) {
                return self::INVOICE_EXPIRED;
            }

            if (SubscriptionAmounts::policy() !== null && ! isset($invoice->request_snapshot['tax_policy'])) {
                return self::INVOICE_SUPERSEDED;
            }
        }

        return $this->matchesInvoiceTerms($subscription, $invoice) ? null : self::INVOICE_SUPERSEDED;
    }

    private function hasCapturedPayment(SubscriptionInvoice $invoice): bool
    {
        return $invoice->paid_at !== null || $invoice->payment_reference !== null
            || $this->repository->hasSuccessfulPayment((int) $invoice->tenant_id, (int) $invoice->id);
    }

    private function recordRenewalBlock(TenantSubscription $subscription, string $action, array $details): void
    {
        if ($subscription->exception_code !== $action) {
            $this->repository->saveTerms($subscription, ['exception_code' => $action]);
            $this->repository->audit((int) $subscription->tenant_id, $action, $details);
        }
    }

    public function renewalNoticeStillApplies(TenantSubscription $subscription, string $action, ?int $planId, ?int $invoiceId): bool
    {
        $plan = $subscription->pendingPlan ?? $subscription->plan;
        $now = now();
        if ($subscription->cancel_at_period_end || $subscription->exception_code === 'paid_unprovisioned'
            || $subscription->period_ends_at->gt($now) || $this->nextRenewalEnd($subscription, $plan)->lte($now)
            || ($action !== 'renewal_invoice_blocked' && $planId !== null && $planId !== (int) $plan->id)) {
            return false;
        }

        [, $existing] = $this->renewalInvoice($subscription);
        if ($action === 'renewal_due') {
            return $existing !== null && ($invoiceId === null || $invoiceId === (int) $existing->id)
                && in_array($existing->status, [BillingInvoiceStatus::PENDING, BillingInvoiceStatus::FAILED], true)
                && $this->staleInvoiceReason($subscription, $existing) === null && ! $this->hasCapturedPayment($existing);
        }
        if ($subscription->exception_code !== $action || $existing?->status === BillingInvoiceStatus::VOID) {
            return false;
        }

        $open = $this->repository->openInvoices((int) $subscription->tenant_id)
            ->first(fn (SubscriptionInvoice $invoice): bool => $this->staleInvoiceReason($subscription, $invoice) === null || $this->hasCapturedPayment($invoice));
        if (($open?->request_snapshot['kind'] ?? null) === 'activation' && $this->matchesInvoiceTerms($subscription, $open)) {
            return false;
        }
        $blocker = $this->renewalBlockingInvoice($subscription, $open, $existing);
        if ($action === 'renewal_invoice_blocked') {
            return $blocker !== null && ($invoiceId === null || $invoiceId === (int) $blocker->id)
                && ($blocker->status === BillingInvoiceStatus::PAID || $open?->id === $blocker->id);
        }
        if ($action !== 'scheduled_change_blocked' || $existing !== null || $blocker !== null) {
            return false;
        }

        try {
            $this->assertFits((int) $subscription->tenant_id, $plan);
        } catch (ValidationException) {
            return true;
        }

        return false;
    }

    private function renewalBlockingInvoice(TenantSubscription $subscription, ?SubscriptionInvoice $open, ?SubscriptionInvoice $existing): ?SubscriptionInvoice
    {
        if (($open !== null && $existing?->id !== $open->id) || ($existing !== null && ! $this->matchesInvoiceTerms($subscription, $existing))) {
            return $open ?? $existing;
        }

        return null;
    }

    public function dueTenantIds(int $afterTenantId = 0, int $limit = 200): array
    {
        return $this->repository->subscriptionsDue($afterTenantId, $limit);
    }

    private function requireSubscription(int $tenantId): TenantSubscription
    {
        return $this->repository->subscription($tenantId, true) ?? throw new ModelNotFoundException;
    }

    private function cycleEnd(CarbonInterface $start, SubscriptionPlan $plan): CarbonInterface
    {
        return $plan->billing_cycle === BillingCycle::ANNUAL ? $start->copy()->addYearNoOverflow() : $start->copy()->addMonthNoOverflow();
    }

    private function nextRenewalEnd(TenantSubscription $subscription, SubscriptionPlan $plan): CarbonInterface
    {
        $start = $subscription->period_ends_at;
        $end = $this->cycleEnd($start, $plan);
        if ($plan->billing_cycle !== $subscription->plan->billing_cycle) {
            return $end;
        }
        $anchorDay = $subscription->billing_anchor_day ?? $subscription->period_starts_at->day;
        if ($plan->billing_cycle === BillingCycle::ANNUAL) {
            $anchorMonth = $subscription->billing_anchor_month ?? $subscription->period_starts_at->month;
            $end->day(1)->month($anchorMonth);
        }

        return $end->day(min($anchorDay, $end->daysInMonth));
    }

    private function termsSnapshot(TenantSubscription $subscription): array
    {
        return ['base_plan_id' => (int) $subscription->plan_id, 'base_status' => $subscription->status->value,
            'base_period_end' => $subscription->period_ends_at->toIso8601String(),
            'base_pending_plan_id' => $subscription->pending_plan_id === null ? null : (int) $subscription->pending_plan_id,
            'base_cancel_at_period_end' => (bool) $subscription->cancel_at_period_end, 'base_terms_revision' => $subscription->terms_revision];
    }

    private function matchesQuoteTerms(TenantSubscription $subscription, array $snapshot): bool
    {
        $validWindow = ($snapshot['kind'] ?? null) === 'activation'
            ? $this->requiresActivation($subscription)
            : $subscription->status->value === ($snapshot['base_status'] ?? null) && $subscription->period_ends_at->gt(now());

        return $validWindow
            && $this->matchesTerms($subscription, $snapshot)
            && $subscription->terms_revision === ($snapshot['base_terms_revision'] ?? 0);
    }

    private function requiresActivation(TenantSubscription $subscription): bool
    {
        $state = SubscriptionAccess::describe($subscription, true, now())['state'];
        if ($state === 'grace' || $state === 'sales_restricted') {
            [, $invoice] = $this->renewalInvoice($subscription);

            return $state === 'sales_restricted' || $invoice?->status === BillingInvoiceStatus::VOID
                || $this->nextRenewalEnd($subscription, $subscription->pendingPlan ?? $subscription->plan)->lte(now());
        }

        return $state !== 'active';
    }

    private function matchesTerms(TenantSubscription $subscription, array $snapshot): bool
    {
        $current = $this->termsSnapshot($subscription);

        return $current['base_plan_id'] === (int) ($snapshot['base_plan_id'] ?? 0)
            && $current['base_period_end'] === ($snapshot['base_period_end'] ?? null)
            && $current['base_pending_plan_id'] === ($snapshot['base_pending_plan_id'] ?? null)
            && $current['base_cancel_at_period_end'] === ($snapshot['base_cancel_at_period_end'] ?? false);
    }

    private function matchesInvoiceTerms(TenantSubscription $subscription, SubscriptionInvoice $invoice, bool $reconciling = false): bool
    {
        if ((int) $invoice->tenant_id !== (int) $subscription->tenant_id || (int) $invoice->subscription_id !== (int) $subscription->id) {
            return false;
        }

        $snapshot = $invoice->request_snapshot;
        if (array_key_exists('base_terms_revision', $snapshot)) {
            return $this->matchesTerms($subscription, $snapshot)
                && ($reconciling || $subscription->terms_revision === $snapshot['base_terms_revision']);
        }

        // Older invoices did not record revision or cancellation state.
        if (($snapshot['kind'] ?? null) === 'renewal') {
            return ! $subscription->cancel_at_period_end
                && (int) ($subscription->pending_plan_id ?? $subscription->plan_id) === (int) $invoice->plan_id
                && $subscription->period_ends_at->equalTo($invoice->period_starts_at);
        }

        return $this->matchesTerms($subscription, $snapshot) && $subscription->terms_revision === 0;
    }

    private function invoiceServiceEnd(SubscriptionInvoice $invoice, SubscriptionPlan $plan): CarbonInterface
    {
        if (($invoice->request_snapshot['period_starts_on_settlement'] ?? false) && $invoice->paid_at !== null) {
            return $this->cycleEnd($invoice->paid_at, $plan);
        }

        return $invoice->period_ends_at;
    }

    private function assertFits(int $tenantId, SubscriptionPlan $plan, ?array $packs = null): void
    {
        $packs ??= $this->repository->subscription($tenantId)?->capacity_packs ?? [];
        if (! SubscriptionCapacityPacks::compatible($plan, $packs)) {
            $this->invalid('plan_id', __('subscription::billing.plan_draft_changed'));
        }
        foreach ($this->repository->usage($tenantId, true) as $resource => $count) {
            $limit = SubscriptionCapacityPacks::limit($plan, $resource, $packs);
            if ($limit !== null && $count > (int) $limit) {
                $this->invalid('max_'.$resource, __('subscription::app.quota-exceeded', ['resource' => $resource, 'limit' => $limit]), 'capacity_exceeded');
            }
        }
        if (! $plan->marketplace_enabled) {
            try {
                $this->commerce->assertModeChange($tenantId, false);
            } catch (ValidationException $exception) {
                $this->invalid('vendor_marketplace_enabled', $exception->getMessage(), 'marketplace_exit_blocked');
            }
        }
    }

    private function createInvoice(TenantSubscription $subscription, SubscriptionPlan $plan, string $key, array $snapshot): SubscriptionInvoice
    {
        $snapshot += ['feature_keys' => $plan->effectiveFeatureKeys()];
        $planSnapshot = $plan->only(['id', 'slug', 'version', 'price', 'currency_code', 'billing_cycle', 'max_products', 'max_vendors', 'max_staff', 'max_branches', 'max_orders', 'marketplace_enabled', 'trial_days', 'grace_days']);
        $planSnapshot['feature_keys'] = $snapshot['feature_keys'];
        $invoice = $this->repository->createInvoice(['tenant_id' => $subscription->tenant_id, 'subscription_id' => $subscription->id, 'plan_id' => $plan->id,
            'number' => 'CJ-SUB-'.strtoupper(Str::random(18)), 'idempotency_key' => $key,
            'request_snapshot' => $snapshot, 'plan_snapshot' => $planSnapshot,
            'currency_code' => $snapshot['currency_code'], 'subtotal' => $snapshot['subtotal'], 'tax_total' => $snapshot['tax_total'], 'total' => $snapshot['total'],
            'status' => BillingInvoiceStatus::PENDING->value, 'is_test' => $plan->is_test,
            'period_starts_at' => $snapshot['period_start'], 'period_ends_at' => $snapshot['period_end'],
            'due_at' => $snapshot['kind'] === 'renewal' ? $snapshot['period_start'] : now()]);
        $this->lifecycle->invoiceIssued($subscription, $invoice);
        if (bccomp($invoice->total, '0.00', 2) === 0) {
            $this->repository->saveInvoiceStatus($invoice, ['status' => BillingInvoiceStatus::PAID->value, 'paid_at' => now(), 'payment_reference' => 'no-charge:'.$invoice->id]);
            $this->applyPaidInvoice($subscription, $invoice);
            $this->repository->audit((int) $subscription->tenant_id, 'no_charge_invoice_applied', ['invoice_id' => $invoice->id]);
        }

        return $invoice;
    }

    private function invalid(string $field, string $message, ?string $reason = null): never
    {
        if ($reason !== null) {
            throw new SubscriptionRuleViolation($reason, $field, $message);
        }

        throw ValidationException::withMessages([$field => $message]);
    }
}
