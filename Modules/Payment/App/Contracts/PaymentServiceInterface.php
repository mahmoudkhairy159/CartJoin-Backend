<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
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
     * capabilities()->kind (manual vs online).
     */
    public function initiate(Order $order): PaymentInitiationResult;

    /**
     * Get active payment methods for a tenant.
     *
     * @return Collection<int, PaymentGateway>
     */
    public function getActiveMethods(int $tenantId): Collection;

    /**
     * Process an incoming webhook payload.
     */
    public function handleWebhook(string $provider, array $payload, string $rawBody): void;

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
     * Process a recorded webhook event (called by ProcessPaymentWebhookJob).
     */
    public function processWebhookEvent(int $eventId, int $paymentId, array $normalized): void;
}
