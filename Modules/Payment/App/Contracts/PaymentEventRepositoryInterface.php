<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Modules\Payment\App\Models\PaymentEvent;

/**
 * Repository contract for PaymentEvent.
 */
interface PaymentEventRepositoryInterface
{
    /**
     * Create a payment event (raw webhook payload storage).
     */
    public function create(array $data): PaymentEvent;

    /**
     * Check if an event already exists by idempotency key.
     */
    public function findByIdempotencyKey(string $idempotencyKey): ?PaymentEvent;

    /**
     * Mark an event as processed.
     */
    public function markProcessed(int $id): void;
}
