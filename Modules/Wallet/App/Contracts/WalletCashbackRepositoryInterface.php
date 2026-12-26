<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\Order\App\Models\Order;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Models\WalletCashbackGrant;

interface WalletCashbackRepositoryInterface
{
    public function appendPolicy(int $tenantId, int $currencyId, int $rate, int $actorId): void;

    public function hasDelivery(Order $order): bool;

    public function hasOutstandingEntitlement(WalletAccount $account): bool;

    public function candidates(int $tenantId, int $after): Collection;

    public function policyRate(int $tenantId, int $currencyId): int;

    public function activity(int $tenantId, int $userId, int $page): LengthAwarePaginator;

    public function lockGrant(int $tenantId, int $orderId): ?WalletCashbackGrant;

    public function orderPolicy(int $tenantId, int $currencyId, int $orderId): ?object;

    public function grantReward(int $tenantId, array $attributes): WalletCashbackGrant;

    public function persistGrant(WalletCashbackGrant $grant): void;
}
