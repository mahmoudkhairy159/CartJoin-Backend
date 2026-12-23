<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Modules\Invoice\App\DTOs\PaymentInitiationResult;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentGateway;

/**
 * Central payment service contract.
 */
interface PaymentServiceInterface
{
    /**
     * 079-multi-vendor-checkout: initiate payment for a given invoice — one
     * payment now covers all of the invoice's N vendor-split orders (a
     * single-vendor checkout's invoice has exactly one order, the N=1 case
     * of the same model).
     *
     * Delegates to the tenant's active gateway driver based on
     * capabilities()->kind (manual vs online). When $provider is given it must
     * match one of the tenant's active gateways, otherwise
     * InvalidArgumentException is thrown — a customer's chosen payment method
     * is never silently swapped for another.
     */
    public function initiate(Invoice $invoice, ?string $provider = null): PaymentInitiationResult;

    /**
     * Resolve a customer's own order (404-safe, tenant + owner scoped),
     * then initiate payment for its parent invoice. Keeps
     * order-ownership lookup inside the service layer instead of the
     * controller (ARCH-001).
     */
    public function initiateForCustomerOrder(int $orderId, int $tenantId, int $userId, ?string $provider = null): PaymentInitiationResult;

    public function customerInvoicePaymentAction(int $invoiceId, int $tenantId, int $userId): array;

    public function resumeCustomerInvoicePayment(int $invoiceId, int $tenantId, int $userId, ?string $provider = null): array;

    /**
     * Get active payment methods for a tenant.
     *
     * @return Collection<int, PaymentGateway>
     */
    public function getActiveMethods(int $tenantId, bool $guest = false): Collection;

    /**
     * Process an incoming webhook request.
     *
     * Takes the live Request rather than a payload array so signature headers
     * and query parameters survive to verification.
     *
     * @return bool True when the event was accepted (processed, quarantined or
     *              an idempotent replay); false when it must be rejected with
     *              a 4xx — unknown provider, unparseable payload, or a failed
     *              signature check.
     */
    public function handleWebhook(string $provider, Request $request): bool;

    /**
     * Upload proof of payment (bank transfer only).
     */
    public function uploadProof(int $paymentId, int $userId, UploadedFile $file): Payment;

    /**
     * Resolve the tenant-scoped proof file for streaming to an authorized
     * approver (GAP-001). Throws (→ 404) when the payment doesn't belong to
     * the tenant or carries no proof.
     *
     * @return array{disk: string, path: string}
     */
    public function getProofFileForTenant(int $paymentId, int $tenantId): array;

    /**
     * Approve a manual-capture payment.
     */
    public function approveManualCapture(int $paymentId, string $actorType, int $actorId): Payment;

    /**
     * Reject a manual-capture payment.
     */
    public function rejectManualCapture(int $paymentId, string $reason, string $actorType, int $actorId): Payment;

    /**
     * Ensure a zero-total order is settled immediately.
     */
    public function ensureZeroTotalSettlement(Order $order): void;

    /**
     * List payments for a tenant.
     */
    public function listPayments(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Get a single payment (tenant-scoped, 404 on cross-tenant).
     */
    public function getPayment(int $paymentId, int $tenantId): Payment;

    /**
     * List payments across all tenants (platform-admin surface only). Rows
     * carry `order` (number + owner) and `currency` for direct rendering.
     */
    public function listPaymentsGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Get a single payment without tenant scoping (platform-admin only),
     * with `order` and `currency` eager-loaded.
     */
    public function getPaymentGlobal(int $paymentId): Payment;

    /**
     * List payments belonging to one customer within a tenant.
     */
    public function listPaymentsForUser(int $tenantId, int $userId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Get a single payment owned by the given customer (404 otherwise).
     */
    public function getPaymentForUser(int $paymentId, int $userId): Payment;

    /**
     * Process a recorded webhook event (called by ProcessPaymentWebhookJob).
     */
    public function processWebhookEvent(int $eventId, int $paymentId, array $normalized): void;

    /**
     * Resolve the Payment a normalized webhook payload refers to, by
     * provider transaction reference first and payment intent reference
     * second. Shared by webhook ingestion and the recovery sweeper
     * (RetryFailedPaymentWebhooksJob) so both use identical resolution
     * rules (BUG-013).
     */
    public function resolvePaymentFromNormalizedWebhook(string $provider, array $normalized): ?Payment;

    /**
     * BE-3: expire every PENDING online payment of a tenant whose intent's
     * `expires_at` has passed. Runs a real provider inquiry first — paid is
     * processed through the webhook success path, a verified decline starts
     * the configured window before cancellation and release, and
     * unknown is retried on the next tick under the attempt cap.
     */
    public function expireStalePayments(int $tenantId): void;

    /**
     * BE-3: run one provider inquiry for a payment and apply its outcome
     * through the webhook state machine. Returns the normalized observation,
     * or null when the provider could not be reached / the result is
     * inconclusive ("unknown" — never "failed").
     *
     * @return array<string, mixed>|null
     */
    public function inquirePayment(int $paymentId): ?array;

    /**
     * BE-3: lightweight buyer polling payload for the payment return page.
     * Owner-scoped (404 otherwise). When the latest online payment is still
     * PENDING and older than 30 seconds, a throttled inquiry (cache lock, at
     * most one per 30 seconds per payment) runs before answering.
     *
     * @return array{invoice_id: int, invoice_status: string, invoice_number: ?string, payment_status: ?string, amount_due: string, currency_code: ?string, can_retry: bool, retry_deadline: ?string}
     */
    public function invoicePaymentStatus(int $invoiceId, int $tenantId, int $userId): array;

    /**
     * Reconcile a previously unmatched event against a provider inquiry.
     * An unverified orphan cannot drive a transition. Tenant callers may only replay events that
     * resolve to their own payments (404 otherwise); unresolved events are
     * visible only to the platform admin ($tenantId null).
     *
     * @return array{matched: bool, payment_id: ?int, dispatched: bool, event_id: int}
     */
    public function replayUnmatchedEvent(int $eventId, ?int $tenantId): array;
}
