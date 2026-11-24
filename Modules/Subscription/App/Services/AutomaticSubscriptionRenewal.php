<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Payment\App\Gateways\PaymobGateway;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Enums\BillingInvoiceStatus;
use Modules\Subscription\App\Enums\HostedPaymentSessionStatus;
use Modules\Subscription\App\Jobs\CollectAutomaticSubscriptionRenewal;
use Modules\Subscription\App\Models\SubscriptionPaymentSession;
use Modules\Subscription\App\Repositories\SubscriptionPaymentSessionRepository;
use Modules\Subscription\App\Repositories\SubscriptionRepository;
use Modules\Subscription\App\Support\BillingEnvironment;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final readonly class AutomaticSubscriptionRenewal
{
    public function __construct(
        private SubscriptionRepository $billing,
        private SubscriptionPaymentSessionRepository $attempts,
        private SubscriptionServiceInterface $subscriptions,
        private PaymobGateway $paymob,
        private BillingNoticeSettingsService $addresses,
    ) {}

    public function state(int $tenantId): array
    {
        $mandate = DB::table('subscription_renewal_mandates')->where('tenant_id', $tenantId)->first(['accepted_at', 'revoked_at']);

        return ['available' => self::available(), 'enabled' => $mandate !== null && $mandate->revoked_at === null,
            'accepted_at' => $mandate?->accepted_at];
    }

    public function update(int $tenantId, int $actorId, bool $enable, ?int $invoiceId): array
    {
        if (! $enable) {
            return DB::transaction(function () use ($tenantId): array {
                $this->billing->lockTenant($tenantId);
                $changed = DB::table('subscription_renewal_mandates')->where('tenant_id', $tenantId)->whereNull('revoked_at')
                    ->update(['provider_token' => null, 'revoked_at' => now(), 'updated_at' => now(), 'revision' => DB::raw('revision + 1')]);
                if ($changed > 0) {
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
            $old = DB::table('subscription_renewal_mandates')->where('tenant_id', $tenantId)->first();
            DB::table('subscription_renewal_mandates')->updateOrInsert(['tenant_id' => $tenantId], [
                'payer_id' => $actorId, 'invoice_id' => $invoiceId, 'provider_token' => Crypt::encryptString($card),
                'revision' => ($old->revision ?? 0) + 1, 'accepted_at' => now(), 'revoked_at' => null,
                'created_at' => $old->created_at ?? now(), 'updated_at' => now(),
            ]);
            $this->billing->audit($tenantId, 'automatic_renewal_authorized', ['invoice_id' => $invoiceId]);

            return $this->state($tenantId);
        }, 3);
    }

    public function dispatchDue(): void
    {
        if (! self::available()) {
            return;
        }
        DB::table('subscription_invoices as invoices')
            ->join('subscription_renewal_mandates as mandates', 'invoices.tenant_id', '=', 'mandates.tenant_id')
            ->join('tenant_subscriptions as terms', 'invoices.subscription_id', '=', 'terms.id')
            ->join('tenants', 'invoices.tenant_id', '=', 'tenants.id')->where('tenants.is_active', 1)
            ->whereNull('mandates.revoked_at')->whereNotNull('mandates.provider_token')
            ->where('terms.cancel_at_period_end', 0)->where('terms.paid_grace_ends_at', '>', now())
            ->whereColumn('terms.period_ends_at', 'invoices.period_starts_at')->where('invoices.due_at', '<=', now())
            ->whereIn('invoices.status', [BillingInvoiceStatus::PENDING->value, BillingInvoiceStatus::FAILED->value])
            ->select(['invoices.id', 'invoices.tenant_id'])
            ->chunkById(100, function ($invoices): void {
                foreach ($invoices as $invoice) {
                    CollectAutomaticSubscriptionRenewal::dispatch((int) $invoice->tenant_id, (int) $invoice->id);
                }
            }, 'invoices.id', 'id');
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
            $mandate = DB::table('subscription_renewal_mandates')->where('tenant_id', $tenantId)->whereNull('revoked_at')->first();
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
            $count = SubscriptionPaymentSession::query()->where('tenant_id', $tenantId)->where('invoice_id', $invoiceId)
                ->where('is_automatic', 1)->count();
            $retry = [0, 1, 3][$count] ?? null;
            if ($retry === null || $invoice->due_at->copy()->addDays($retry)->isFuture()) {
                return null;
            }
            if ($invoice->status === BillingInvoiceStatus::FAILED) {
                $invoice->update(['status' => BillingInvoiceStatus::PENDING, 'failure_code' => null]);
            }
            $attempt = SubscriptionPaymentSession::create(['tenant_id' => $tenantId, 'invoice_id' => $invoiceId,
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
                    $authorized = DB::table('subscription_renewal_mandates')->where('tenant_id', $tenantId)
                        ->where('revision', $mandate->revision)->whereNull('revoked_at')->exists();
                    $current = $this->billing->invoice($tenantId, (int) $invoice->id, true);
                    abort_unless($bound !== null && $authorized && $this->billing->tenantActive($tenantId)
                        && self::available() && $this->subscriptions->canCollectInvoice($tenantId, $current), 409);
                }, 3);
            });
        } catch (\Throwable) {
            $attempt->update(['status' => HostedPaymentSessionStatus::REVIEW]);
            $this->billing->audit($tenantId, 'automatic_renewal_requires_review', ['invoice_id' => $invoiceId, 'attempt_id' => $attempt->id]);
        }
    }

    private function payer(int $tenantId, int $id): ?TenantAdmin
    {
        $actor = TenantAdmin::query()->where('tenant_id', $tenantId)->where('is_active', 1)->where('blocked', 0)
            ->where('branch_access_restricted', 0)->whereNull('deleted_by_user_at')->find($id);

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
