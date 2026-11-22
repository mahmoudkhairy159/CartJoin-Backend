<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Payment\App\Gateways\PaymobGateway;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Subscription\App\Contracts\LiveSubscriptionPaymentInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Enums\BillingInvoiceStatus;
use Modules\Subscription\App\Enums\HostedPaymentSessionStatus;
use Modules\Subscription\App\Models\SubscriptionPaymentSession;
use Modules\Subscription\App\Models\SubscriptionInvoice;
use Modules\Subscription\App\Repositories\SubscriptionPaymentSessionRepository;
use Modules\Subscription\App\Repositories\SubscriptionRepository;
use Modules\Subscription\App\Support\BillingEnvironment;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final readonly class PaymobSubscriptionPayment implements LiveSubscriptionPaymentInterface
{
    public function __construct(
        private SubscriptionRepository $billing,
        private SubscriptionPaymentSessionRepository $sessions,
        private SubscriptionServiceInterface $subscriptions,
        private PaymobGateway $paymob,
    ) {}

    public function createSession(int $tenantId, int $invoiceId, TenantAdmin $actor): array
    {
        [$invoice, $session, $created, $payer] = DB::transaction(function () use ($tenantId, $invoiceId, $actor): array {
            $this->billing->lockTenant($tenantId);
            $payer = TenantAdmin::query()->where('tenant_id', $tenantId)->where('is_active', 1)->where('blocked', 0)
                ->where('branch_access_restricted', 0)->whereNull('deleted_by_user_at')->findOrFail($actor->id);
            abort_unless($payer->hasPermission('subscriptions.manage'), 404);
            $invoice = $this->billing->invoice($tenantId, $invoiceId, true);
            abort_unless(! $invoice->is_test && BillingEnvironment::livePaymentsAvailable($invoice->currency_code), 503, __('subscription::billing.live_unavailable'));
            abort_unless(in_array($invoice->status, [BillingInvoiceStatus::PENDING, BillingInvoiceStatus::FAILED], true)
                && $invoice->period_ends_at->isFuture() && bccomp($invoice->total, '0.00', 2) > 0
                && ! $this->billing->hasSuccessfulPayment($tenantId, $invoiceId), 409, __('subscription::billing.invoice_stale'));

            $session = $this->sessions->findForInvoice($tenantId, $invoiceId);
            if ($session !== null) {
                abort_unless($session->status === HostedPaymentSessionStatus::READY && filled($session->redirect_url), 409, __('subscription::billing.live_review'));

                return [$invoice, $session, false, $payer];
            }

            if (! filter_var($payer->email ?? '', FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['email' => __('subscription::billing.live_email_required')]);
            }
            $session = SubscriptionPaymentSession::create(['tenant_id' => $tenantId, 'invoice_id' => $invoiceId,
                'public_id' => (string) Str::uuid(), 'status' => HostedPaymentSessionStatus::STARTING]);

            return [$invoice, $session, true, $payer];
        }, 3);

        if ($created) {
            try {
                $intent = $this->paymob->createIntent($this->gateway(), [
                    'amount' => $invoice->total, 'currency' => $invoice->currency_code, 'order_reference' => 'CJ-SUB-'.$session->public_id,
                    'notification_url' => rtrim((string) config('app.url'), '/').route('webhooks.subscription-payments.paymob', [], false),
                    'billing_data' => ['first_name' => $payer->name, 'last_name' => 'Merchant', 'phone_number' => $payer->phone,
                        'email' => $payer->email, 'country' => 'EG', 'city' => 'NA', 'state' => 'NA', 'street' => 'NA',
                        'building' => 'NA', 'floor' => 'NA', 'apartment' => 'NA', 'postal_code' => 'NA'],
                ]);
                if (! ctype_digit((string) ($intent['provider_intent_id'] ?? ''))
                    || ! str_starts_with((string) ($intent['redirect_url'] ?? ''), 'https://egypt.paymob.com/')) {
                    throw new \UnexpectedValueException;
                }
                $session->update(['provider_order_id' => $intent['provider_intent_id'], 'redirect_url' => $intent['redirect_url'], 'status' => HostedPaymentSessionStatus::READY]);
            } catch (\Throwable) {
                $session->update(['status' => HostedPaymentSessionStatus::REVIEW]);
                $this->billing->audit($tenantId, 'live_payment_session_review_required', ['invoice_id' => $invoiceId, 'session_id' => $session->public_id]);
                abort(503, __('subscription::billing.live_review'));
            }
        }

        return ['session_id' => $session->public_id, 'redirect_url' => $session->redirect_url];
    }

    public function handlePaymobCallback(Request $request): void
    {
        abort_unless($this->paymob->verifyWebhookSignature($this->gateway(), $request, $request->getContent()), 403);
        $object = $request->json('obj', []);
        abort_unless(is_array($object) && (int) ($object['integration_id'] ?? 0) > 0
            && (int) $object['integration_id'] === (int) config('subscription.paymob.integration_id'), 403);

        $event = $this->observation($object);
        if ($event === null) {
            return;
        }

        // An early callback can arrive while the provider response is still in flight.
        $session = $this->sessions->findForProviderOrder($event['provider_intent_id']) ?? abort(503);
        $this->record($session, $event);
    }

    public function reconcile(int $tenantId, int $invoiceId): SubscriptionInvoice
    {
        $this->billing->invoice($tenantId, $invoiceId);
        $session = $this->sessions->findForInvoice($tenantId, $invoiceId) ?? abort(404);
        abort_unless(filled($session->provider_order_id) && filled(config('subscription.paymob.api_key')), 409, __('subscription::billing.live_review'));

        $transaction = $this->paymob->lookupTransaction($this->gateway(), $session->provider_order_id, null);
        $event = is_array($transaction) && (int) ($transaction['integration_id'] ?? 0) === (int) config('subscription.paymob.integration_id')
            ? $this->observation($transaction) : null;
        abort_unless($event !== null && $event['provider_intent_id'] === $session->provider_order_id, 409, __('subscription::billing.live_review'));
        $this->record($session, $event);

        return $this->billing->invoice($tenantId, $invoiceId);
    }

    private function observation(array $object): ?array
    {
        if (filter_var($object['pending'] ?? true, FILTER_VALIDATE_BOOLEAN)
            || filter_var($object['is_refunded'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || filter_var($object['is_voided'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || (filter_var($object['is_auth'] ?? false, FILTER_VALIDATE_BOOLEAN) && ! filter_var($object['is_capture'] ?? false, FILTER_VALIDATE_BOOLEAN))) {
            return null;
        }

        $event = $this->paymob->handleWebhook(['obj' => $object]);
        if (! in_array($event['event_type'], ['payment.succeeded', 'payment.failed'], true)) {
            return null;
        }
        $orderId = $event['provider_intent_id'];
        abort_unless(is_string($orderId) && ctype_digit($orderId) && ctype_digit($event['provider_event_id'])
            && is_string($event['amount']) && is_string($event['currency']), 422);
        return $event;
    }

    private function record(SubscriptionPaymentSession $session, array $event): void
    {
        $this->subscriptions->recordVerifiedPaymobPayment((int) $session->tenant_id, (int) $session->invoice_id,
            $event['provider_event_id'], $event['currency'], $event['amount'], $event['event_type'] === 'payment.succeeded');
    }

    private function gateway(): PaymentGateway
    {
        return new PaymentGateway(['config' => config('subscription.paymob', [])]);
    }
}
