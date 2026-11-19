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
    public function getActiveMethods(int $tenantId): Collection;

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
}
