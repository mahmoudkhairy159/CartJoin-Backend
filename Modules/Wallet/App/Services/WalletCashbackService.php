<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use App\Support\ApiPagination;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Loyalty\App\Contracts\OrderRewardRepositoryInterface;
use Modules\Order\App\Contracts\PaidOrderItemBasisInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Wallet\App\Contracts\WalletAccountServiceInterface;
use Modules\Wallet\App\Contracts\WalletCashbackInterface;
use Modules\Wallet\App\Contracts\WalletLedgerServiceInterface;
use Modules\Wallet\App\DTOs\Ledger\CreditWalletData;
use Modules\Wallet\App\DTOs\Ledger\DebitWalletData;
use Modules\Wallet\App\Enums\WalletCashbackStatus;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;
use Modules\Wallet\App\Exceptions\WalletInvalidAmountException;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;
use Modules\Wallet\App\Models\WalletCashbackGrant;
use Modules\Wallet\App\Repositories\WalletCashbackRepository;
use Modules\Wallet\App\Support\Money;

final class WalletCashbackService implements WalletCashbackInterface
{
    public function __construct(
        private readonly WalletCashbackRepository $grants,
        private readonly OrderRewardRepositoryInterface $purchases,
        private readonly PaidOrderItemBasisInterface $basis,
        private readonly WalletAccountServiceInterface $accounts,
        private readonly WalletLedgerServiceInterface $ledger,
        private readonly WalletReconciliationService $reconciliation,
    ) {}

    public function policy(int $tenantId, int $currencyId): array
    {
        $rate = $this->grants->policies($tenantId, $currencyId)->orderByDesc('id')->value('basis_points');

        return ['currency_id' => $currencyId, 'basis_points' => (int) $rate];
    }

    public function configure(int $tenantId, int $currencyId, int $basisPoints, int $actorId): array
    {
        if ($basisPoints < 0 || $basisPoints > 10000) {
            throw new \InvalidArgumentException('Invalid cashback rate.');
        }

        return DB::transaction(function () use ($tenantId, $currencyId, $basisPoints, $actorId): array {
            $this->grants->appendPolicy($tenantId, $currencyId, $basisPoints, $actorId);

            return $this->policy($tenantId, $currencyId);
        }, 3);
    }

    public function activity(int $tenantId, int $userId, int $page): array
    {
        $rows = $this->grants->queryForTenant($tenantId)->where('user_id', $userId)
            ->where(fn ($q) => $q->where('status', WalletCashbackStatus::RECOVERY->value)->orWhere('expected_amount', '>', 0)->orWhere('posting_version', '>', 0))
            ->with('currency:id,code')->orderByDesc('id')->paginate(25, ['*'], 'page', max(1, $page));

        return ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(),
            'pagination' => ApiPagination::metadata($rows),
            'items' => $rows->getCollection()->map(fn (WalletCashbackGrant $row) => [
                'order_id' => (int) $row->order_id, 'currency_id' => (int) $row->currency_id,
                'currency_code' => $row->currency?->code,
                'basis_points' => (int) $row->basis_points, 'status' => $row->status->label(),
                'expected_amount' => $row->expected_amount, 'posted_amount' => $row->posted_amount,
            ])->all()];
    }

    public function reconcile(int $tenantId, int $orderId): void
    {
        DB::transaction(function () use ($tenantId, $orderId): void {
            $order = $this->purchases->lockOrder($tenantId, $orderId);
            if ($order->user_id === null || $order->is_guest_checkout || $order->isReplacement() || $order->settlement_completed_at === null) {
                return;
            }
            $grant = $this->grants->queryForTenant($tenantId)->where('order_id', $orderId)->lockForUpdate()->first();
            $policy = $this->grants->policies($tenantId, (int) $order->currency_id)->where('after_order_id', '<', $orderId)
                ->orderByDesc('id')->first();
            if ($grant === null && (! $policy || (int) $policy->basis_points === 0)) {
                return;
            }
            $refunds = $this->purchases->refunds($order);
            $facts = $this->purchases->facts($order, $refunds, false);
            $void = $facts['test'] || $order->status === OrderStatus::CANCELLED || $order->payment_status === PaymentStatus::REFUNDED;
            if (! $void && ($order->settlement_review_at !== null || ! in_array($order->payment_status, [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND], true))) {
                return;
            }
            $grant ??= $this->grants->create(['tenant_id' => $tenantId, 'order_id' => $orderId, 'user_id' => $order->user_id,
                'currency_id' => $order->currency_id, 'policy_id' => $policy->id, 'basis_points' => $policy->basis_points,
                'posted_amount' => '0.00', 'posting_version' => 0]);
            $accountId = null;
            try {
                // Revenue, returned merchandise and posting direction are derived solely from owned order records.
                $expected = $void ? '0.00' : $this->expected($order, $refunds, (int) $grant->basis_points);
                $grant->expected_amount = $expected;
                if (! $void && ! $this->grants->hasDelivery($order)) {
                    $grant->status = WalletCashbackStatus::PENDING;
                } else {
                    $delta = Money::sub($expected, $grant->posted_amount);
                    if (Money::ne($delta, '0.00')) {
                        $accountId = $this->accounts->resolveOrCreate($tenantId, (int) $grant->user_id, (int) $grant->currency_id);
                        $this->post($grant, $accountId, $delta);
                    }
                    $grant->status = WalletCashbackStatus::POSTED;
                }
            } catch (WalletStateConflictException|WalletInvalidAmountException|\DomainException $exception) {
                $accountId ??= $this->accounts->resolveOrCreate($tenantId, (int) $grant->user_id, (int) $grant->currency_id);
                $grant->status = WalletCashbackStatus::RECOVERY;
                $this->reconciliation->openRecoveryCase($tenantId, $accountId, 'cashback:'.$grant->id, [
                    'order_id' => $orderId, 'grant_id' => $grant->id, 'expected' => $grant->expected_amount,
                    'posted' => $grant->posted_amount, 'error_class' => $exception::class,
                ]);
            }
            $grant->updated_at = now();
            $grant->save();
        }, 3);
    }

    /** Prorate retained, discounted merchandise excluding tax by the original externally funded share. */
    private function expected(Order $order, Collection $refunds, int $rate): string
    {
        $basis = $this->basis->forOrder((int) $order->tenant_id, (int) $order->id);
        $original = $basis->paidShipping;
        $retained = '0.00';
        foreach ($basis->items as $item) {
            $original = Money::add($original, $item->paidGross);
            $retained = Money::add($retained, Money::sub($item->paidGross, Money::min($item->paidGross, $item->taxAmount)));
        }
        foreach ($refunds as $refund) {
            if ((int) $refund->currency_id !== (int) $order->currency_id) {
                throw new \DomainException('Refund currency differs from the purchased currency.');
            }
            $attributed = (string) ($refund->shipping_amount ?? '0.00');
            foreach ($refund->items as $item) {
                $retained = Money::sub($retained, (string) $item->amount);
                $attributed = Money::add($attributed, Money::add((string) $item->amount, (string) $item->tax_amount));
            }
            if (Money::ne($attributed, (string) $refund->amount)) {
                throw new \DomainException('Refund merchandise and shipping do not match its settled amount.');
            }
        }
        if (! Money::gt($original, '0.00') || ! Money::gt($retained, '0.00')) {
            return '0.00';
        }
        $external = Money::sub($original, Money::add((string) ($order->wallet_total ?? '0'), (string) ($order->gift_card_total ?? '0')));
        if (Money::lt($external, '0') || ($order->external_payment_due !== null && Money::ne($external, (string) $order->external_payment_due))) {
            throw new \DomainException('Purchased funding does not match its retained checkout totals.');
        }

        return bcdiv(bcmul(bcmul($retained, $external, 4), (string) $rate, 4), bcmul($original, '10000', 2), 2);
    }

    private function post(WalletCashbackGrant $grant, int $accountId, string $delta): void
    {
        $credit = Money::gt($delta, '0');
        $amount = $credit ? $delta : bcsub('0', $delta, 2);
        $version = (int) $grant->posting_version + 1;
        $key = "cashback:{$grant->tenant_id}:{$grant->id}:{$version}";
        $arguments = [
            'tenantId' => (int) $grant->tenant_id, 'walletAccountId' => $accountId, 'currencyId' => (int) $grant->currency_id,
            'amount' => $amount, 'entryType' => $credit ? WalletLedgerEntryType::CASHBACK_CREDIT : WalletLedgerEntryType::CASHBACK_REVERSAL_DEBIT,
            'idempotencyKey' => $key, 'sourceEventKey' => $key, 'payloadHash' => hash('sha256', $key.'|'.$delta),
            'sourceType' => 'wallet_cashback_grant', 'sourceId' => (int) $grant->id, 'sourceLineKey' => (string) $version,
            'correlationId' => 'order:'.$grant->order_id,
        ];
        if ($credit) {
            $this->ledger->credit(new CreditWalletData(...$arguments));
        } else {
            $this->ledger->debit(new DebitWalletData(...$arguments));
        }
        $grant->posted_amount = Money::add($grant->posted_amount, $delta);
        $grant->posting_version = $version;
    }
}
