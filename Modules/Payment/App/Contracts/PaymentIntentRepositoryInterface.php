<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentIntent;

interface PaymentIntentRepositoryInterface
{
    public function intentForCase(int $tenantId, int $intentId): ?PaymentIntent;

    public function create(array $data): PaymentIntent;

    public function update(array $data, int $id): PaymentIntent;

    public function latestPaidHostedOrder(int $tenantId, int $userId, string $merchant): ?string;

    public function latestForInvoice(int $tenantId, int $invoiceId): ?PaymentIntent;

    public function hasOpenHostedAttempt(int $tenantId, ?int $invoiceId = null): bool;

    public function openHostedInvoiceIds(int $tenantId, array $invoiceIds): array;

    public function uniqueProviderIntent(string $provider, string $reference, bool $processingOnly = false): ?PaymentIntent;

    public function anotherIntentUses(PaymentIntent $intent, string $reference): bool;

    public function lockIntent(int $tenantId, ?int $intentId): ?PaymentIntent;

    public function lockIntentOrFail(int $tenantId, int $intentId): PaymentIntent;

    public function recordAllocations(PaymentIntent $intent, array $allocations): void;

    public function hasAllocations(PaymentIntent $intent): bool;

    public function allocations(PaymentIntent $intent): Collection;

    public function changeCodIntent(Payment $payment, array $changes): void;

    public function saveChanges(PaymentIntent $record, array $changes): void;
}
