<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Payment\App\Gateways\PaymobGateway;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Subscription\App\Contracts\AutomaticSubscriptionRenewalInterface;
use Modules\Subscription\App\Contracts\SubscriptionBillingRepositoryInterface;
use Modules\Subscription\App\Contracts\SubscriptionPaymentSessionRepositoryInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Enums\BillingInvoiceStatus;
use Modules\Subscription\App\Enums\HostedPaymentSessionStatus;
use Modules\Subscription\App\Jobs\CollectAutomaticSubscriptionRenewal;
use Modules\Subscription\App\Support\BillingEnvironment;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final readonly class AutomaticSubscriptionRenewal implements AutomaticSubscriptionRenewalInterface
{
    public function __construct(
        private SubscriptionBillingRepositoryInterface $billing,
        private SubscriptionPaymentSessionRepositoryInterface $attempts,
        private SubscriptionServiceInterface $subscriptions,
        private PaymobGateway $paymob,
        private BillingNoticeSettingsService $addresses,
    ) {}

    public function state(int $tenantId): array
    {
        $mandate = $this->attempts->mandateState($tenantId);

        return ['available' => self::available(), 'enabled' => $mandate !== null && $mandate->revoked_at === null,
            'accepted_at' => $mandate?->accepted_at];
    }

    public function update(int $tenantId, int $actorId, bool $enable, ?int $invoiceId): array
    {
        if (! $enable) {
            return DB::transaction(function () use ($tenantId): array {
                $this->billing->lockTenant($tenantId);
                if ($this->attempts->revokeMandate($tenantId)) {
                    $this->billing->audit($tenantId, 'automatic_renewal_revoked', []);
                }

                return $this->state($tenantId);
            });
        }

        abort_unless(self::available() && $this->payer($tenantId, $actorId) !== null && $invoiceId !== null, 409);
        $invoice = $this->billing->invoice($tenantId, $invoiceId);
        $attempt = $this->attempts->findForInvoice($tenantId, $invoiceId);
        abort_unless(! $invoice->is_test && $invoice->status === BillingInvoiceStatus::PAID && $invoice->currency_code === 'EGP'
            && in_array($invoice->request_snapshot['kind'] ?? null, ['activation', 'renewal'], true)
            && $invoice->paid_at?->gte(now()->subDays(30)) && $attempt?->resolved_at !== null && ! $attempt->is_automatic
            && (int) $attempt->payer_id === $actorId && $attempt->provider_order_id !== null, 409);
        $card = $this->paymob->savedCardToken($this->gateway(), $attempt->provider_order_id);
        abort_unless($card !== null, 409, __('subscription::billing.automatic_card_unavailable'));

        return DB::transaction(function () use ($tenantId, $actorId, $invoiceId, $card): array {
            $this->billing->lockTenant($tenantId);
            abort_unless($this->billing->tenantActive($tenantId) && $this->payer($tenantId, $actorId) !== null, 409);
            $this->attempts->authorizeMandate($tenantId, $actorId, $invoiceId, Crypt::encryptString($card));
            $this->billing->audit($tenantId, 'automatic_renewal_authorized', ['invoice_id' => $invoiceId]);

            return $this->state($tenantId);
        }, 3);
    }

    public function dispatchDue(): void
    {
        if (! self::available()) {
            return;
        }
        foreach ($this->attempts->dueAutomaticInvoices() as $invoice) {
            CollectAutomaticSubscriptionRenewal::dispatch((int) $invoice->tenant_id, (int) $invoice->id);
        }
    }

    public function collect(int $tenantId, int $invoiceId): void
    {
        if (! self::available()) {
            return;
        }
        $claim = DB::transaction(function () use ($tenantId, $invoiceId): ?array {
            $this->billing->lockTenant($tenantId);
            $invoice = $this->billing->invoice($tenantId, $invoiceId, true);
            $term = $this->billing->subscription($tenantId, true);
            $mandate = $this->attempts->activeMandate($tenantId);
            if ($term === null || $term->cancel_at_period_end || ! $term->paid_grace_ends_at?->isFuture()
                || $mandate?->provider_token === null || ! $this->billing->tenantActive($tenantId)
                || $invoice->is_test || $invoice->currency_code !== 'EGP' || $invoice->due_at->isFuture()
                || ($invoice->request_snapshot['kind'] ?? null) !== 'renewal' || ! isset($invoice->request_snapshot['tax_policy'])
                || ! $this->subscriptions->canCollectInvoice($tenantId, $invoice)
                || $this->attempts->unresolvedForOtherInvoice($tenantId, $invoiceId)
                || $this->billing->hasUnresolvedProviderSession($tenantId, $invoiceId)) {
                return null;
            }
            $consentedInvoice = $this->billing->invoice($tenantId, (int) $mandate->invoice_id);
            if ($consentedInvoice->plan_id !== $invoice->plan_id || $consentedInvoice->currency_code !== $invoice->currency_code
                || bccomp($invoice->total, $consentedInvoice->total, 2) > 0) {
                return null;
            }
            $actor = $this->payer($tenantId, (int) $mandate->payer_id);
            if ($actor === null) {
                return null;
            }
            $count = $this->attempts->automaticAttemptCount($tenantId, $invoiceId);
            $retry = [0, 1, 3][$count] ?? null;
            if ($retry === null || $invoice->due_at->copy()->addDays($retry)->isFuture()) {
                return null;
            }
            if ($invoice->status === BillingInvoiceStatus::FAILED) {
                $this->billing->saveInvoiceStatus($invoice, ['status' => BillingInvoiceStatus::PENDING, 'failure_code' => null]);
            }
            $attempt = $this->attempts->startAttempt($tenantId, $invoiceId, [
                'payer_id' => $actor->id, 'public_id' => (string) Str::uuid(), 'status' => HostedPaymentSessionStatus::STARTING,
                'is_automatic' => 1, 'integration_id' => (int) config('subscription.automatic_renewal.integration_id'), 'expires_at' => now()->addMinutes(15)]);
            $this->billing->audit($tenantId, 'automatic_renewal_claimed', ['invoice_id' => $invoiceId, 'attempt' => $count + 1]);

            return [$attempt, $invoice, $actor, $mandate];
        }, 3);

        if ($claim === null) {
            return;
        }
        [$attempt, $invoice, $actor, $mandate] = $claim;
        try {
            $this->paymob->chargeSavedCard($this->gateway(automatic: true), [
                'amount' => $invoice->total, 'currency' => $invoice->currency_code, 'order_reference' => 'CJ-SUB-'.$attempt->public_id,
                'notification_url' => rtrim((string) config('app.url'), '/').route('webhooks.subscription-payments.paymob', [], false),
                'billing_data' => ['first_name' => $actor->name, 'last_name' => 'Merchant', 'phone_number' => $actor->phone,
                    'email' => $actor->email, 'country' => 'EG', 'city' => 'NA', 'state' => 'NA', 'street' => 'NA',
                    'building' => 'NA', 'floor' => 'NA', 'apartment' => 'NA', 'postal_code' => 'NA'],
            ], Crypt::decryptString($mandate->provider_token), function (string $order) use ($tenantId, $attempt, $invoice, $mandate): void {
                DB::transaction(function () use ($tenantId, $attempt, $invoice, $mandate, $order): void {
                    $this->billing->lockTenant($tenantId);
                    $bound = $this->attempts->bindVerifiedReference('CJ-SUB-'.$attempt->public_id, $order);
                    $authorized = $this->attempts->mandateAuthorized($tenantId, (int) $mandate->revision);
                    $current = $this->billing->invoice($tenantId, (int) $invoice->id, true);
                    abort_unless($bound !== null && $bound->resolved_at === null && $bound->status === HostedPaymentSessionStatus::STARTING
                        && $authorized && $this->billing->tenantActive($tenantId)
                        && self::available() && $this->subscriptions->canCollectInvoice($tenantId, $current), 409);
                }, 3);
            });
        } catch (\Throwable) {
            DB::transaction(function () use ($tenantId, $attempt, $invoiceId): void {
                $this->billing->lockTenant($tenantId);
                $current = $this->attempts->lockSession($attempt);
                if ($current->resolved_at !== null || $current->status !== HostedPaymentSessionStatus::STARTING) {
                    return;
                }
                $this->attempts->saveSession($current, ['status' => HostedPaymentSessionStatus::REVIEW]);
                $this->billing->audit($tenantId, 'automatic_renewal_requires_review', ['invoice_id' => $invoiceId, 'attempt_id' => $current->id]);
            }, 3);
        }
    }

    private function payer(int $tenantId, int $id): ?TenantAdmin
    {
        $actor = $this->billing->billingPayer($tenantId, $id);

        return $actor !== null && $actor->hasPermission('subscriptions.manage') && $this->addresses->verifiedHash($actor) !== null ? $actor : null;
    }

    private function gateway(bool $automatic = false): PaymentGateway
    {
        $config = config('subscription.paymob', []);
        if ($automatic) {
            $config['integration_id'] = (int) config('subscription.automatic_renewal.integration_id');
        }

        return new PaymentGateway(['config' => $config]);
    }

    private static function available(): bool
    {
        return (bool) config('subscription.automatic_renewal.enabled') && BillingEnvironment::livePaymentsAvailable('EGP')
            && (int) config('subscription.automatic_renewal.integration_id') > 0;
    }
}
