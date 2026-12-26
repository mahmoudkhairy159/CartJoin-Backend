<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Illuminate\Support\Collection;

interface CohortFundingRepositoryInterface
{
    public function observePayment(array $source, ?array $capture): void;

    public function observeOrder(array $source): void;

    public function payments(int $tenantId, ?int $invoiceId, ?int $orderId): Collection;

    public function settlements(int $tenantId, ?int $invoiceId, ?int $orderId): Collection;

    public function hasPayment(int $tenantId, int $paymentId): bool;

    public function orders(int $tenantId, ?int $invoiceId, ?int $orderId): Collection;

    public function sourcePayments(int $tenantId, ?int $invoiceId, ?int $orderId): Collection;

    public function intentIsTest(int $tenantId, ?int $intentId): bool;

    public function targetIsValid(int $tenantId, ?int $invoiceId, ?int $orderId): bool;

    public function intentMatches(int $tenantId, ?int $intentId, ?int $invoiceId, ?int $orderId, int $currencyId): bool;

    public function zeroChargeCouponProof(int $tenantId, int $orderId): ?object;
}
