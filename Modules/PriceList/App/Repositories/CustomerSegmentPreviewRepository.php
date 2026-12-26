<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\PriceList\App\Contracts\CustomerSegmentPreviewRepositoryInterface;
use Modules\PriceList\App\Models\UserGroup;
use Modules\Refund\App\Enums\RefundStatus;

final class CustomerSegmentPreviewRepository extends CustomBaseRepository implements CustomerSegmentPreviewRepositoryInterface
{
    public function model(): string
    {
        return UserGroup::class;
    }

    public function storeCurrency(int $tenantId): ?object
    {
        return DB::table('tenant_settings')->join('currencies', 'currencies.id', '=', 'tenant_settings.currency_id')
            ->where('tenant_settings.tenant_id', $tenantId)->first(['currencies.id', 'currencies.code']);
    }

    public function countMatches(int $tenantId, CarbonImmutable $after, CarbonImmutable $until, int $minimumOrders, ?string $minimumNetSpend, ?int $currencyId): int
    {
        return DB::query()->fromSub(
            $this->matchingCustomers($tenantId, $after, $until, $minimumOrders, $minimumNetSpend, $currencyId),
            'matching_customers',
        )->count();
    }

    public function matchingCustomers(int $tenantId, CarbonImmutable $after, CarbonImmutable $until, int $minimumOrders, ?string $minimumNetSpend, ?int $currencyId): Builder
    {
        $purchases = DB::table('orders as o')
            ->join('tenant_customers as relationship', fn ($join) => $join
                ->on('relationship.user_id', '=', 'o.user_id')->on('relationship.tenant_id', '=', 'o.tenant_id'))
            ->join('users as buyer', 'buyer.id', '=', 'relationship.user_id')
            ->where('o.tenant_id', $tenantId)->whereBetween('o.paid_at', [$after, $until])
            ->whereIn('o.payment_status', [PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value])
            ->whereNull('o.replacement_for_return_id')->where('o.is_gift_card_purchase', 0)
            ->whereNotExists(fn ($evidence) => $evidence->selectRaw('1')->from('cohort_payment_evidence as evidence')
                ->whereColumn('evidence.tenant_id', 'o.tenant_id')->where('evidence.is_test', 1)
                ->where(fn ($match) => $match->whereColumn('evidence.order_id', 'o.id')
                    ->orWhereColumn('evidence.invoice_id', 'o.invoice_id')))
            ->where('relationship.is_active', 1)->where('relationship.blocked', 0)
            ->where('buyer.is_active', 1)->where('buyer.blocked', 0)->where('buyer.is_guest', 0)
            ->whereNull('buyer.deleted_by_user_at')
            ->select('o.user_id', 'relationship.id as tenant_customer_id')
            ->groupBy('o.user_id', 'relationship.id')->havingRaw('COUNT(*) >= ?', [$minimumOrders]);

        if ($minimumNetSpend !== null) {
            $refunds = DB::table('refunds')->where('tenant_id', $tenantId)
                ->where('currency_id', $currencyId)->where('status', RefundStatus::SUCCEEDED->value)
                ->whereRaw('COALESCE(settled_at, updated_at) <= ?', [$until])
                ->select('order_id')->selectRaw('SUM(amount) AS amount')->groupBy('order_id');

            $purchases->leftJoinSub($refunds, 'returned', 'returned.order_id', '=', 'o.id')
                ->where('o.currency_id', $currencyId)
                ->havingRaw(
                    'SUM(CASE WHEN o.grand_total > COALESCE(returned.amount, 0) THEN o.grand_total - COALESCE(returned.amount, 0) ELSE 0 END) >= CAST(? AS DECIMAL(12,2))',
                    [$minimumNetSpend],
                );
        }

        return $purchases;
    }
}
