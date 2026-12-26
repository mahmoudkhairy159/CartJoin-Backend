<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\SettlementPayout\App\Models\SettlementPaymentEvidence;

interface SettlementPaymentEvidenceRepositoryInterface
{
    public function order(int $tenantId, int $orderId): ?object;

    public function capturedPayment(int $tenantId, int $paymentId, object $order): ?object;

    public function allocation(int $tenantId, object $order, object $payment): ?object;

    public function isSharedPayment(object $payment): bool;

    public function movementAllocations(SettlementPaymentEvidence $entry): iterable;

    public function movementHasConflictingIdentity(SettlementPaymentEvidence $entry): bool;

    public function sharedMovementGroupsForOrders(int $tenantId, array $orderIds): iterable;

    public function refundAmounts(int $tenantId, int $orderId, ?int $refundId = null): iterable;

    public function saleAmounts(int $tenantId, int $vendorId, int $currencyId, int $orderId): iterable;

    public function codOrders(int $tenantId, array $orderIds): iterable;

    public function statementOrderIds(int $tenantId, int $statementId): array;

    public function chargebackGroups(int $tenantId, array $orderIds): iterable;

    public function postedRefundAmounts(SettlementPaymentEvidence $entry): iterable;

    public function listForTenant(int $tenantId, array $filters, int $perPage): LengthAwarePaginator;

    public function byReference(int $tenantId, string $reference): ?SettlementPaymentEvidence;

    public function decisionExists(int $tenantId, string $key): bool;

    public function lockForReview(int $tenantId, int $id): SettlementPaymentEvidence;

    public function persist(SettlementPaymentEvidence $entry): SettlementPaymentEvidence;

    public function originalChargeback(SettlementPaymentEvidence $row, array $debitKinds): ?SettlementPaymentEvidence;

    public function reversedAmounts(SettlementPaymentEvidence $row, ?string $through): iterable;

    public function chargebackEffects(int $tenantId, int $orderId): iterable;

    public function sellerHasCustody(SettlementPaymentEvidence $row): bool;

    public function originalPaymentRefund(SettlementPaymentEvidence $row): ?object;

    public function custodyDecision(int $tenantId, int $orderId): ?SettlementPaymentEvidence;

    public function firstUnprovenRefund(int $tenantId, int $orderId, array $refundIds, ?string $cutoff): ?int;

    public function pendingDebitEffects(int $tenantId, int $vendorId, int $currencyId): iterable;

    public function approvedBefore(int $tenantId, int $vendorId, int $currencyId, string $cutoff): iterable;

    public function markPosted(int $tenantId, int $id): bool;

    public function wasPosted(int $tenantId, int $id): bool;
}
