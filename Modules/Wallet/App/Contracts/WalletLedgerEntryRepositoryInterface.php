<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Wallet\App\Models\WalletLedgerEntry;

interface WalletLedgerEntryRepositoryInterface
{
    public function replayForUpdate(int $tenantId, string $key, string $source): ?WalletLedgerEntry;

    public function findByIdempotencyKey(int $tenantId, string $key): ?WalletLedgerEntry;

    public function findBySourceEventKey(int $tenantId, string $key): ?WalletLedgerEntry;

    public function findCompensationFor(int $tenantId, int $entryId, bool $lock = true): ?WalletLedgerEntry;

    public function page(int $tenantId, int $accountId, array $filters, int $perPage, int $page): LengthAwarePaginator;

    public function recent(int $tenantId, int $accountId, int $limit): Collection;

    public function findEntry(int $tenantId, int $id): ?WalletLedgerEntry;

    public function sumSignedForAccount(int $tenantId, int $accountId): string;

    public function appendEntry(int $tenantId, array $attributes): WalletLedgerEntry;

    public function wasReversed(int $tenantId, int $entryId): bool;

    public function lockedRefundEntries(int $tenantId, int $refundId): Collection;

    public function refundEffects(int $tenantId, int $refundId, int $entryId, int $paymentId, int $accountId): \Illuminate\Support\Collection;

    public function lockRefundEffect(int $tenantId, int $refundId, string $component): ?object;

    public function recordRefundEffect(WalletLedgerEntry $entry, int $refundId, ?int $paymentId, ?int $itemId, string $component, string $amount): void;
}
