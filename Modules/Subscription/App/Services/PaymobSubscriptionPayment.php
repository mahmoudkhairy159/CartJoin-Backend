<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Payment\App\Gateways\PaymobGateway;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Subscription\App\Contracts\LiveSubscriptionPaymentInterface;
use Modules\Subscription\App\Contracts\SubscriptionBillingRepositoryInterface;
use Modules\Subscription\App\Contracts\SubscriptionFinanceRepositoryInterface;
use Modules\Subscription\App\Contracts\SubscriptionPaymentSessionRepositoryInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Enums\BillingInvoiceStatus;
use Modules\Subscription\App\Enums\HostedPaymentSessionStatus;
use Modules\Subscription\App\Jobs\ProcessSubscriptionProviderObservation;
use Modules\Subscription\App\Models\SubscriptionInvoice;
use Modules\Subscription\App\Models\SubscriptionPaymentSession;
use Modules\Subscription\App\Models\SubscriptionProviderObservation;
use Modules\Subscription\App\Support\BillingEnvironment;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final readonly class PaymobSubscriptionPayment implements LiveSubscriptionPaymentInterface
{
    public function __construct(
        private SubscriptionBillingRepositoryInterface $billing,
        private SubscriptionPaymentSessionRepositoryInterface $sessions,
        private SubscriptionFinanceRepositoryInterface $finance,
        private SubscriptionServiceInterface $subscriptions,
        private PaymobGateway $paymob,
        private TenantContextInterface $context,
        private BillingNoticeSettingsService $addresses,
    ) {}

    public function createSession(int $tenantId, int $invoiceId, TenantAdmin $actor): array
    {
        [$invoice, $session, $created, $payer] = DB::transaction(function () use ($tenantId, $invoiceId, $actor): array {
            $this->billing->lockTenant($tenantId);
            $payer = $this->billing->billingPayer($tenantId, (int) $actor->id) ?? abort(404);
            abort_unless($payer->hasPermission('subscriptions.manage'), 404);
            $invoice = $this->billing->invoice($tenantId, $invoiceId, true);
            abort_unless($this->billing->tenantActive($tenantId)
                && $this->subscriptions->canCollectInvoice($tenantId, $invoice)
                && ! $this->sessions->unresolvedForOtherInvoice($tenantId, $invoiceId), 409, __('subscription::billing.invoice_stale'));
            abort_unless(! $invoice->is_test && BillingEnvironment::livePaymentsAvailable($invoice->currency_code), 503, __('subscription::billing.live_unavailable'));
            abort_unless(in_array($invoice->status, [BillingInvoiceStatus::PENDING, BillingInvoiceStatus::FAILED], true)
                && $invoice->period_ends_at->isFuture() && bccomp($invoice->total, '0.00', 2) > 0
                && ! $this->billing->hasSuccessfulPayment($tenantId, $invoiceId), 409, __('subscription::billing.invoice_stale'));

            $deadline = $invoice->request_snapshot['payment_deadline'] ?? null;
            $expiresAt = $invoice->period_ends_at->min(now()->addMinutes(15));
            if ($deadline !== null) {
                $expiresAt = $expiresAt->min(Carbon::parse($deadline));
            }
            abort_unless($expiresAt->isFuture() && isset($invoice->request_snapshot['tax_policy']),
                409, __('subscription::billing.invoice_stale'));
            if ($this->addresses->verifiedHash($payer) === null) {
                throw ValidationException::withMessages(['email' => __('subscription::billing.live_email_required')]);
            }

            $session = $this->sessions->findForInvoice($tenantId, $invoiceId);
            if ($session !== null && $session->resolved_at === null) {
                abort_unless($session->status === HostedPaymentSessionStatus::READY
                    && $session->resolved_at === null && $session->expires_at?->isFuture()
                    && filled($session->redirect_url), 409, __('subscription::billing.live_review'));

                return [$invoice, $session, false, $payer];
            }

            if (! filter_var($payer->email ?? '', FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['email' => __('subscription::billing.live_email_required')]);
            }
            if ($invoice->status === BillingInvoiceStatus::FAILED) {
                $this->billing->saveInvoiceStatus($invoice, ['status' => BillingInvoiceStatus::PENDING, 'failure_code' => null]);
            }
            $session = $this->sessions->startAttempt($tenantId, $invoiceId, [
                'public_id' => (string) Str::uuid(), 'status' => HostedPaymentSessionStatus::STARTING,
                'expires_at' => $expiresAt, 'payer_id' => $payer->id, 'integration_id' => (int) config('subscription.paymob.integration_id')]);

            return [$invoice, $session, true, $payer];
        }, 3);

        if ($created) {
            try {
                $intent = $this->paymob->createIntent($this->gateway(), [
                    'amount' => $invoice->total, 'currency' => $invoice->currency_code, 'order_reference' => 'CJ-SUB-'.$session->public_id,
                    'expiration' => max(1, $session->expires_at->timestamp - now()->timestamp),
                    'return_url' => $this->returnUrl($tenantId, $session->public_id),
                    'notification_url' => rtrim((string) config('app.url'), '/').route('webhooks.subscription-payments.paymob', [], false),
                    'billing_data' => ['first_name' => $payer->name, 'last_name' => 'Merchant', 'phone_number' => $payer->phone,
                        'email' => $payer->email, 'country' => 'EG', 'city' => 'NA', 'state' => 'NA', 'street' => 'NA',
                        'building' => 'NA', 'floor' => 'NA', 'apartment' => 'NA', 'postal_code' => 'NA'],
                ]);
                if (! ctype_digit((string) ($intent['provider_intent_id'] ?? ''))
                    || ! str_starts_with((string) ($intent['redirect_url'] ?? ''), 'https://accept.paymob.com/')) {
                    throw new \UnexpectedValueException;
                }
                $bound = $this->sessions->bindVerifiedReference('CJ-SUB-'.$session->public_id, $intent['provider_intent_id']);
                if ($bound === null || (int) $bound->id !== (int) $session->id) {
                    throw new \UnexpectedValueException;
                }
                $session = DB::transaction(function () use ($tenantId, $session, $intent): SubscriptionPaymentSession {
                    $this->billing->lockTenant($tenantId);
                    $current = $this->sessions->lockSession($session);
                    if ($current->resolved_at === null && $current->status === HostedPaymentSessionStatus::STARTING) {
                        $this->sessions->saveSession($current, ['redirect_url' => $intent['redirect_url'], 'status' => HostedPaymentSessionStatus::READY]);
                    }

                    return $current;
                }, 3);
            } catch (\Throwable) {
                DB::transaction(function () use ($tenantId, $session, $invoiceId): void {
                    $this->billing->lockTenant($tenantId);
                    $current = $this->sessions->lockSession($session);
                    if ($current->resolved_at !== null || $current->status !== HostedPaymentSessionStatus::STARTING) {
                        return;
                    }
                    $this->sessions->saveSession($current, ['status' => HostedPaymentSessionStatus::REVIEW]);
                    $this->billing->audit($tenantId, 'live_payment_session_review_required', ['invoice_id' => $invoiceId, 'session_id' => $current->public_id]);
                }, 3);
                abort(503, __('subscription::billing.live_review'));
            }
        }

        $current = $this->billing->invoice($tenantId, $invoiceId);
        abort_unless($session->resolved_at === null && $session->status === HostedPaymentSessionStatus::READY
            && filled($session->redirect_url) && $this->billing->tenantActive($tenantId) && $this->subscriptions->canCollectInvoice($tenantId, $current),
            409, __('subscription::billing.invoice_stale'));

        return ['session_id' => $session->public_id, 'redirect_url' => $session->redirect_url];
    }

    public function handlePaymobCallback(Request $request): void
    {
        if ($request->json('type') === 'TOKEN') {
            return;
        }
        abort_unless($this->paymob->verifyWebhookSignature($this->gateway(), $request, $request->getContent()), 403);
        $object = $request->json('obj', []);
        abort_unless(is_array($object) && (int) ($object['integration_id'] ?? 0) > 0
            && ($this->allowedIntegration((int) $object['integration_id'])
                || $this->sessions->hasProviderIntegration((string) data_get($object, 'order.id'), (int) $object['integration_id'])), 403);

        $event = $this->observation($object, retainNonTerminal: true);
        if ($event === null) {
            return;
        }

        $observation = $this->retain($event, $object);
        ProcessSubscriptionProviderObservation::dispatch($observation->id)->afterCommit();
    }

    public function retryObservations(): void
    {
        foreach ($this->finance->retryableObservationIds() as $id) {
            ProcessSubscriptionProviderObservation::dispatch((int) $id);
        }
    }

    public function processObservation(int $id): void
    {
        $this->context->central(function () use ($id): void {
            $observation = $this->finance->observation($id);
            if ($observation->processed_at !== null) {
                return;
            }
            $session = $this->sessions->findForProviderOrder($observation->provider_order_id);
            if ($session === null && $observation->reference_hint !== null) {
                $transaction = $this->paymob->lookupTransactionByReference($this->gateway(), $observation->reference_hint);
                if ($transaction !== null && (string) data_get($transaction, 'order.id') === $observation->provider_order_id
                    && (int) ($transaction['integration_id'] ?? 0) === (int) $observation->integration_id) {
                    $session = $this->sessions->bindVerifiedReference($observation->reference_hint, $observation->provider_order_id);
                }
            }
            if ($session === null) {
                $this->finance->saveObservation($observation, ['retry_at' => now()->addMinutes(10)]);

                return;
            }
            $this->applyObservation($session, $observation);
        });
    }

    public function reconcile(int $tenantId, int $invoiceId): SubscriptionInvoice
    {
        $this->billing->invoice($tenantId, $invoiceId);
        $session = $this->sessions->findForInvoice($tenantId, $invoiceId) ?? abort(404);
        $transaction = $this->paymob->lookupTransactionByReference($this->gateway(), 'CJ-SUB-'.$session->public_id);
        if ($transaction === null && $session->provider_order_id !== null) {
            $transaction = $this->paymob->lookupTransaction($this->gateway(), $session->provider_order_id, null);
        }
        $event = is_array($transaction) && (int) ($transaction['integration_id'] ?? 0) === $this->sessionIntegration($session)
            ? $this->observation($transaction) : null;
        if (($event === null || $event['event_type'] === 'payment.failed') && $session->provider_order_id !== null) {
            $order = $this->paymob->lookupOrder($this->gateway(), $session->provider_order_id);
            if ($order !== null && filter_var($order['is_canceled'] ?? false, FILTER_VALIDATE_BOOLEAN)
                && in_array($order['paid_amount_cents'] ?? null, [0, '0'], true)) {
                DB::transaction(function () use ($tenantId, $invoiceId, $session): void {
                    $this->billing->lockTenant($tenantId);
                    $session = $this->sessions->lockSession($session);
                    if ($session->resolved_at === null && ! $this->billing->hasSuccessfulPayment($tenantId, $invoiceId)) {
                        $this->sessions->saveSession($session, ['resolved_at' => now(), 'redirect_url' => null]);
                        $this->billing->audit($tenantId, 'live_payment_provider_order_closed', ['invoice_id' => $invoiceId]);
                    }
                }, 3);

                return $this->billing->invoice($tenantId, $invoiceId);
            }
        }
        abort_unless($event !== null, 409, __('subscription::billing.live_review'));
        $session = $this->sessions->bindVerifiedReference('CJ-SUB-'.$session->public_id, $event['provider_intent_id'])
            ?? abort(409, __('subscription::billing.live_review'));
        $this->applyObservation($session, $this->retain($event, $transaction));

        return $this->billing->invoice($tenantId, $invoiceId);
    }

    private function retain(array $event, array $object): SubscriptionProviderObservation
    {
        $reference = data_get($object, 'order.merchant_order_id');
        $date = $object['created_at'] ?? null;
        $occurredAt = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}T/', $date) === 1
            ? rescue(fn () => Carbon::parse($date, 'UTC'), null, false) : null;

        return $this->finance->retainObservation((string) $event['provider_event_id'], $event['event_type'], [
            'provider_order_id' => $event['provider_intent_id'],
            'integration_id' => (int) $object['integration_id'],
            'currency_code' => $event['currency'],
            'amount' => $event['amount'],
            'reference_hint' => is_string($reference) && preg_match('/^CJ-SUB-[a-f0-9-]{36}$/D', $reference) === 1 ? $reference : null,
            'occurred_at' => $occurredAt,
            'retry_at' => now(),
        ]);
    }

    private function applyObservation(SubscriptionPaymentSession $session, SubscriptionProviderObservation $observation): void
    {
        DB::transaction(function () use ($session, $observation): void {
            $this->billing->lockTenant((int) $session->tenant_id);
            $observation = $this->finance->observation((int) $observation->id, true);
            if ($observation->processed_at !== null) {
                return;
            }
            $session = $this->sessions->lockSession($session);
            if ($observation->provider_order_id !== $session->provider_order_id
                || (int) $observation->integration_id !== $this->sessionIntegration($session)) {
                $this->finance->saveObservation($observation, ['retry_at' => now()->addHours(6)]);

                return;
            }
            if (! in_array($observation->event_type, ['payment.succeeded', 'payment.failed'], true)) {
                $this->billing->audit((int) $session->tenant_id, 'live_payment_provider_observation', [
                    'invoice_id' => $session->invoice_id, 'event_id' => $observation->provider_transaction_id, 'event_type' => $observation->event_type,
                ]);
                $this->finance->saveObservation($observation, ['processed_at' => now(),
                    'review_reason' => $observation->event_type === 'payment.refunded' ? 'refund_observed' : null]);

                return;
            }
            $succeeded = $observation->event_type === 'payment.succeeded';
            $this->subscriptions->recordVerifiedPaymobPayment((int) $session->tenant_id, (int) $session->invoice_id,
                $observation->provider_transaction_id, $observation->currency_code, $observation->amount, $succeeded,
                $session->expires_at === null || ($observation->occurred_at?->lte($session->expires_at) ?? false),
                $observation->occurred_at?->toDateTimeString());
            $invoice = $this->billing->invoice((int) $session->tenant_id, (int) $session->invoice_id);
            if (($succeeded && $invoice->payment_reference === 'paymob:'.$observation->provider_transaction_id)
                || (! $succeeded && $session->is_automatic && $invoice->failure_code === 'paymob_declined')) {
                $this->sessions->saveSession($session, ['resolved_at' => now(), 'redirect_url' => null]);
            }
            $term = $this->billing->subscription((int) $session->tenant_id);
            $review = null;
            if ($succeeded) {
                $review = match (true) {
                    $observation->currency_code !== $invoice->currency_code || bccomp($invoice->total, $observation->amount, 2) !== 0 => 'amount_or_currency_mismatch',
                    $invoice->payment_reference !== 'paymob:'.$observation->provider_transaction_id => 'unapplied_capture',
                    (int) $term?->exception_invoice_id === (int) $invoice->id => 'paid_unprovisioned',
                    default => null,
                };
            }
            if ($succeeded && $review !== null && $invoice->payment_reference !== 'paymob:'.$observation->provider_transaction_id) {
                $this->sessions->saveSession($session, ['resolved_at' => null, 'redirect_url' => null, 'status' => HostedPaymentSessionStatus::REVIEW]);
            }
            $this->finance->saveObservation($observation, ['processed_at' => now(), 'review_reason' => $review]);
        }, 3);
    }

    private function returnUrl(int $tenantId, string $reference): ?string
    {
        $origin = rtrim((string) config('subscription.dashboard_url'), '/');
        if (parse_url($origin, PHP_URL_SCHEME) !== 'https' || parse_url($origin, PHP_URL_HOST) === null
            || parse_url($origin, PHP_URL_USER) !== null || parse_url($origin, PHP_URL_QUERY) !== null
            || parse_url($origin, PHP_URL_FRAGMENT) !== null) {
            return null;
        }

        $workspace = $this->billing->workspaceCode($tenantId);

        return $origin.'/subscription?'.http_build_query(['payment_return' => $reference, 'workspace' => $workspace]);
    }

    private function observation(array $object, bool $retainNonTerminal = false): ?array
    {
        $event = $this->paymob->handleWebhook(['obj' => $object]);
        $terminal = in_array($event['event_type'], ['payment.succeeded', 'payment.failed'], true);
        if (! $retainNonTerminal && ! $terminal) {
            return null;
        }
        if (filter_var($object['is_auth'] ?? false, FILTER_VALIDATE_BOOLEAN)
            && ! filter_var($object['is_capture'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            if (! $retainNonTerminal) {
                return null;
            }
            $event['event_type'] = 'payment.authorized';
        }
        $orderId = $event['provider_intent_id'];
        abort_unless(is_string($orderId) && ctype_digit($orderId) && ctype_digit($event['provider_event_id'])
            && is_string($event['amount']) && is_string($event['currency']), 422);
        return $event;
    }

    private function sessionIntegration(SubscriptionPaymentSession $session): int
    {
        return (int) ($session->integration_id ?? config($session->is_automatic ? 'subscription.automatic_renewal.integration_id' : 'subscription.paymob.integration_id'));
    }

    private function allowedIntegration(int $integration): bool
    {
        return $integration === (int) config('subscription.paymob.integration_id')
            || $integration === (int) config('subscription.automatic_renewal.integration_id');
    }

    private function gateway(): PaymentGateway
    {
        return new PaymentGateway(['config' => config('subscription.paymob', [])]);
    }
}
