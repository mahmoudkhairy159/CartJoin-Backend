<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Modules\Payment\App\Models\PaymentEvent;

interface PaymentEventRepositoryInterface
{
    public function create(array $data): PaymentEvent;

    public function findByIdempotencyKey(string $idempotencyKey): ?PaymentEvent;

    public function markProcessed(int $tenantId, int $id): void;

    public function hasReceipt(int $tenantId, int $eventId): bool;

    public function tenantForReceipt(int $eventId): ?int;

    public function forTenant(int $tenantId, int $eventId, bool $lock = false): ?PaymentEvent;

    public function lockForTenantOrFail(int $tenantId, int $eventId): PaymentEvent;

    public function orphan(int $eventId, bool $lock = false): ?PaymentEvent;

    public function saveChanges(PaymentEvent $record, array $changes): void;
}
