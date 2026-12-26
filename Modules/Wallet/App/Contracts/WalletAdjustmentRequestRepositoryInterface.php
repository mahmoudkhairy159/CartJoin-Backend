<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Wallet\App\Models\WalletAdjustmentRequest;

interface WalletAdjustmentRequestRepositoryInterface
{
    public function lockTenant(int $tenantId): void;

    public function createPending(array $attributes): WalletAdjustmentRequest;

    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?WalletAdjustmentRequest;

    public function findByIdempotencyKey(int $tenantId, string $key): ?WalletAdjustmentRequest;

    public function tenantPage(int $tenantId, array $filters, int $perPage, int $page): LengthAwarePaginator;

    public function countPendingForAccount(int $tenantId, int $accountId): int;

    public function updateRequest(WalletAdjustmentRequest $record, array $changes): void;

    public function compensationEvidence(int $tenantId, int $accountId, string $key): ?object;

    public function expirePending(int $tenantId, ?int $accountId = null): void;
}
