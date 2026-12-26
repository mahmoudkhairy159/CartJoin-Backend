<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

use Modules\Wallet\App\Models\WalletAccount;

interface WalletEvidenceRepositoryInterface
{
    public function discrepancies(WalletAccount $account): iterable;

    public function manualDifference(WalletAccount $account, int $adjustmentId): ?string;

    public function hasRefundReceipt(WalletAccount $account, int $order, int $id): bool;

    public function ordersWithoutAccount(int $tenant, int $cursor, int $limit): iterable;

    public function retainedHold(int $tenantId, int $accountId, string $publicId): object;

    public function orderAccountId(int $tenant, int $orderId): ?int;

    public function cashbackRecovered(WalletAccount $account, int $order, int $grant): bool;

    public function tenderRecovered(WalletAccount $account, int $order): bool;
}
