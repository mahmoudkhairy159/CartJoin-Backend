<?php

declare(strict_types=1);

namespace Modules\User\App\Repositories;

use App\Scopes\NotSelfDeletedScope;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\Payment\App\Enums\PaymentIntentStatusCode;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\SupportTicket\App\Enums\SupportTicketStatus;
use Modules\User\App\Contracts\CustomerDuplicateCaseRepositoryInterface;
use Modules\User\App\Models\CustomerDuplicateCase;
use Modules\User\App\Models\User;
use Modules\Wallet\App\Enums\WalletHoldStatus;

final class CustomerDuplicateCaseRepository extends CustomBaseRepository implements CustomerDuplicateCaseRepositoryInterface
{
    public function model(): string
    {
        return CustomerDuplicateCase::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function openCase(int $first, int $second): CustomerDuplicateCase
    {
        $accounts = User::withoutGlobalScope(NotSelfDeletedScope::class)
            ->where('is_guest', 0)->whereIn('id', [$first, $second])
            ->orderBy('id')->lockForUpdate()->get(['id']);
        abort_unless($accounts->count() === 2, 404);

        $case = CustomerDuplicateCase::query()->firstOrCreate([
            'first_customer_id' => $first,
            'second_customer_id' => $second,
        ]);
        if (! $case->exists) {
            throw new \RuntimeException('Duplicate customer case was not saved.');
        }

        return $case;
    }

    public function inventory(int $userId): array
    {
        return [
            'customer_id' => $userId,
            'addresses' => DB::table('user_addresses')->where('user_id', $userId)->count(),
            'purchases' => DB::table('orders')->where('user_id', $userId)->count(),
            'store_relationships' => DB::table('tenant_customers')->where('user_id', $userId)->count(),
            'consents' => DB::table('customer_marketing_consents')->where('user_id', $userId)->count(),
            'group_memberships' => DB::table('user_group_members')->where('user_id', $userId)->count(),
            'reviews' => DB::table('reviews')->where('user_id', $userId)->count(),
            'wallet_balances' => DB::table('wallet_accounts')->where('user_id', $userId)
                ->where(fn ($query) => $query->where('balance', '!=', 0)->orWhere('held_balance', '!=', 0))->count(),
            'wallet_holds' => DB::table('wallet_holds')
                ->join('wallet_accounts', fn ($join) => $join->on('wallet_accounts.id', '=', 'wallet_holds.wallet_account_id')
                    ->on('wallet_accounts.tenant_id', '=', 'wallet_holds.tenant_id'))
                ->where('wallet_accounts.user_id', $userId)->where('wallet_holds.status', WalletHoldStatus::ACTIVE->value)->count(),
            'loyalty_balances' => DB::table('loyalty_accounts')->where('user_id', $userId)
                ->where(fn ($query) => $query->where('points_balance', '!=', 0)->orWhere('reserved_points', '!=', 0))->count(),
        ];
    }

    public function overlappingReviews(int $first, int $second): int
    {
        return DB::table('reviews as first')->join('reviews as second', fn ($join) => $join
            ->on('first.tenant_id', '=', 'second.tenant_id')->on('first.product_id', '=', 'second.product_id'))
            ->where('first.user_id', $first)->where('second.user_id', $second)->count();
    }

    public function unresolvedObligations(int $userId): array
    {
        $openOrders = DB::table('orders')->where('user_id', $userId)
            ->whereNotIn('status', [OrderStatusCode::DELIVERED->value, OrderStatusCode::CANCELLED->value, OrderStatusCode::REFUNDED->value])
            ->count();
        $openRefunds = DB::table('refunds as refund')->join('orders as purchase', fn ($join) => $join
            ->on('purchase.id', '=', 'refund.order_id')->on('purchase.tenant_id', '=', 'refund.tenant_id'))
            ->where('purchase.user_id', $userId)
            ->whereIn('refund.status', [RefundStatus::PENDING->value, RefundStatus::MANUAL_PENDING->value])->count();
        $openReturns = DB::table('return_requests as request')->join('orders as purchase', fn ($join) => $join
            ->on('purchase.id', '=', 'request.order_id')->on('purchase.tenant_id', '=', 'request.tenant_id'))
            ->where('purchase.user_id', $userId)
            ->whereIn('request.status', [ReturnStatus::PENDING->value, ReturnStatus::APPROVED->value,
                ReturnStatus::RECEIVED->value, ReturnStatus::RESTOCKED->value])->count();

        $openSupport = DB::table('support_tickets')->where('creator_id', $userId)
            ->whereIn('creator_type', array_unique([User::class, (new User)->getMorphClass()]))
            ->whereIn('status', SupportTicketStatus::openValues())->count();
        $openPayments = DB::table('payment_intents as intent')
            ->whereIn('intent.status', [PaymentIntentStatusCode::PENDING->value, PaymentIntentStatusCode::REQUIRES_ACTION->value,
                PaymentIntentStatusCode::PROCESSING->value])
            ->where(fn ($scope) => $scope->whereExists(
                fn ($order) => $order->selectRaw('1')->from('orders')->where('user_id', $userId)
                    ->whereColumn('orders.tenant_id', 'intent.tenant_id')->whereColumn('orders.id', 'intent.order_id')
            )->orWhereExists(
                fn ($invoice) => $invoice->selectRaw('1')->from('invoices')->where('user_id', $userId)
                    ->whereColumn('invoices.tenant_id', 'intent.tenant_id')->whereColumn('invoices.id', 'intent.invoice_id')
            ))->count();

        return ['open_orders' => $openOrders, 'open_refunds' => $openRefunds,
            'open_returns' => $openReturns, 'open_support_cases' => $openSupport, 'open_payments' => $openPayments];
    }
}
