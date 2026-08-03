<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Modules\Order\App\DTOs\PaymentInitiationResult;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentGateway;

/**
 * Central payment service contract.
 */
interface PaymentServiceInterface
{
    /**
     * Initiate payment for a given order.
     *
     * Delegates to the tenant's active gateway driver based on
     * capabilities()->kind (manual vs online). When $provider is given it must
     * match one of the tenant's active gateways, otherwise
     * InvalidArgumentException is thrown — a customer's chosen payment method
     * is never silently swapped for another.
     */
    public function initiate(Order $order, ?string $provider = null): PaymentInitiationResult;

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
     * List payments across all tenants (platform-admin surface only).
     */
    public function listPaymentsGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Get a single payment without tenant scoping (platform-admin only).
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
}
