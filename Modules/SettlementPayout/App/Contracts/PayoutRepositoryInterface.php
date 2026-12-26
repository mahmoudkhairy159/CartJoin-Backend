<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\SettlementPayout\App\Models\Payout;
use Modules\SettlementPayout\App\Models\PayoutTransferEvidence;

interface PayoutRepositoryInterface
{
    public function loadAdminReferences(Payout $payout): Payout;

    public function findScoped(int $tenantId, int $id, array $with = []): ?Payout;

    public function findScopedForVendor(int $tenantId, int $vendorId, int $id, array $with = []): ?Payout;

    public function lockScoped(int $tenantId, int $id): ?Payout;

    public function findAny(int $id, array $with = []): ?Payout;

    public function lockAny(int $id): ?Payout;

    public function findForSettlement(int $tenantId, int $settlementId): ?Payout;

    public function lockAttempts(int $tenantId, int $settlementId): iterable;

    public function findReplacement(int $tenantId, int $payoutId): ?Payout;

    public function findByIdempotencyKey(int $tenantId, string $key): ?Payout;

    public function recordTransferEvidence(Payout $payout, array $evidence): void;

    public function transferEvidence(Payout $payout): ?PayoutTransferEvidence;

    public function legacyPaidReferenceExists(string $reference): bool;

    public function listScoped(int $tenantId, array $filters = [], int $perPage = 15, array $with = []): LengthAwarePaginator;

    public function listScopedForVendor(int $tenantId, int $vendorId, array $filters = [], int $perPage = 15, array $with = []): LengthAwarePaginator;

    public function listAll(array $filters = [], int $perPage = 15, array $with = []): LengthAwarePaginator;

    public function createPayout(array $attributes): Payout;

    public function latestNumber(int $tenantId): ?string;

    public function persist(Payout $record): void;
}
