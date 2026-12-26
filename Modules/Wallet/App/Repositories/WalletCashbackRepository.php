<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderFulfillmentReceipt;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Wallet\App\Contracts\WalletCashbackRepositoryInterface;
use Modules\Wallet\App\Enums\WalletCashbackStatus;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Models\WalletCashbackGrant;
use Modules\Wallet\App\Repositories\Concerns\TenantScopedRepository;

final class WalletCashbackRepository extends TenantScopedRepository implements WalletCashbackRepositoryInterface
{
    public function model(): string
    {
        return WalletCashbackGrant::class;
    }

    private function policies(int $tenantId, int $currencyId): Builder
    {
        return DB::table('wallet_cashback_policies')->where('tenant_id', $tenantId)->where('currency_id', $currencyId);
    }

    public function appendPolicy(int $tenantId, int $currencyId, int $rate, int $actorId): void
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
        $old = $this->policies($tenantId, $currencyId)->orderByDesc('id')->first();
        if ((int) ($old->basis_points ?? 0) === $rate) {
            return;
        }
        DB::table('wallet_cashback_policies')->insert([
            'tenant_id' => $tenantId, 'currency_id' => $currencyId, 'basis_points' => $rate,
            'changed_by' => $actorId, 'after_order_id' => (int) Order::where('tenant_id', $tenantId)->max('id'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function hasDelivery(Order $order): bool
    {
        return OrderFulfillmentReceipt::where('tenant_id', $order->tenant_id)->where('order_id', $order->id)
            ->where('target_status', OrderStatusCode::DELIVERED->value)->where('is_test', 0)->exists()
            || $order->statusHistory()->where('tenant_id', $order->tenant_id)->where('to_status', 'delivered')->where('is_test', 0)->exists();
    }

    public function hasOutstandingEntitlement(WalletAccount $account): bool
    {
        $grants = $this->queryForTenant((int) $account->tenant_id)->where('user_id', $account->user_id)->where('currency_id', $account->currency_id);
        if ((clone $grants)->where(fn ($q) => $q->where('status', WalletCashbackStatus::RECOVERY->value)
            ->orWhereColumn('expected_amount', '!=', 'posted_amount'))->exists()) {
            return true;
        }

        return Order::query()->where('tenant_id', $account->tenant_id)->where('user_id', $account->user_id)
            ->where('currency_id', $account->currency_id)->whereNull('replacement_for_return_id')->where('is_guest_checkout', 0)
            ->whereNotIn('status', [OrderStatusCode::CANCELLED->value, OrderStatusCode::REFUNDED->value])
            ->where('external_payment_due', '>', 0)->whereNotIn('id', (clone $grants)->select('order_id'))
            ->whereRaw('(SELECT p.basis_points FROM wallet_cashback_policies p WHERE p.tenant_id = orders.tenant_id AND p.currency_id = orders.currency_id AND p.after_order_id < orders.id ORDER BY p.id DESC LIMIT 1) > 0')
            ->exists();
    }

    /** Each scheduled pass dispatches bounded pages, with replay-safe work scoped to one customer order. */
    public function candidates(int $tenantId, int $after): Collection
    {
        $cutoff = DB::table('wallet_cashback_policies')->where('tenant_id', $tenantId)->min('after_order_id');
        if ($cutoff === null) {
            return collect();
        }

        return DB::table('orders as o')->leftJoin('wallet_cashback_grants as g', function ($join): void {
            $join->on('g.order_id', '=', 'o.id')->on('g.tenant_id', '=', 'o.tenant_id');
        })->where('o.tenant_id', $tenantId)->where('o.id', '>', max($after, (int) $cutoff))
            ->whereNotNull('o.user_id')->where('o.is_guest_checkout', 0)->whereNull('o.replacement_for_return_id')
            ->whereNotNull('o.settlement_completed_at')
            ->where(function (Builder $q): void {
                $q->where(fn (Builder $new) => $new->whereNull('g.id')->whereRaw(
                    '(SELECT p.basis_points FROM wallet_cashback_policies p WHERE p.tenant_id = o.tenant_id AND p.currency_id = o.currency_id AND p.after_order_id < o.id ORDER BY p.id DESC LIMIT 1) > 0'
                ))->orWhere('g.status', WalletCashbackStatus::RECOVERY->value)
                    ->orWhereColumn('o.updated_at', '>=', 'g.updated_at')
                    ->orWhereExists(fn (Builder $refund) => $refund->from('refunds as r')->selectRaw('1')
                        ->whereColumn('r.tenant_id', 'o.tenant_id')->whereColumn('r.order_id', 'o.id')
                        ->where('r.status', RefundStatus::SUCCEEDED->value)->whereColumn('r.updated_at', '>=', 'g.updated_at'))
                    ->orWhereExists(fn (Builder $delivery) => $delivery->from('order_fulfillment_receipts as d')->selectRaw('1')
                        ->whereColumn('d.tenant_id', 'o.tenant_id')->whereColumn('d.order_id', 'o.id')
                        ->whereColumn('d.recorded_at', '>=', 'g.updated_at'))
                    ->orWhereExists(fn (Builder $history) => $history->from('order_status_history as h')->selectRaw('1')
                        ->whereColumn('h.tenant_id', 'o.tenant_id')->whereColumn('h.order_id', 'o.id')
                        ->where('h.to_status', 'delivered')->whereColumn('h.created_at', '>=', 'g.updated_at'));
            })->orderBy('o.id')->limit(100)->pluck('o.id');
    }

    public function policyRate(int $tenantId, int $currencyId): int
    {
        return (int) $this->policies($tenantId, $currencyId)->orderByDesc('id')->value('basis_points');
    }

    public function activity(int $tenantId, int $userId, int $page): LengthAwarePaginator
    {
        return $this->queryForTenant($tenantId)->where('user_id', $userId)
            ->where(fn ($q) => $q->where('status', WalletCashbackStatus::RECOVERY->value)->orWhere('expected_amount', '>', 0)->orWhere('posting_version', '>', 0))
            ->with('currency:id,code')->orderByDesc('id')->paginate(25, ['*'], 'page', max(1, $page));
    }

    public function lockGrant(int $tenantId, int $orderId): ?WalletCashbackGrant
    {
        return $this->queryForTenant($tenantId)->where('order_id', $orderId)->lockForUpdate()->first();
    }

    public function orderPolicy(int $tenantId, int $currencyId, int $orderId): ?object
    {
        return $this->policies($tenantId, $currencyId)->where('after_order_id', '<', $orderId)->orderByDesc('id')->first();
    }

    public function grantReward(int $tenantId, array $attributes): WalletCashbackGrant
    {
        $grant = new WalletCashbackGrant(['tenant_id' => $tenantId] + $attributes);
        if (! $grant->save()) {
            throw new \RuntimeException('Wallet cashback grant was not recorded.');
        }

        return $grant;
    }

    public function persistGrant(WalletCashbackGrant $grant): void
    {
        $this->updateOwned($grant, []);
    }
}
