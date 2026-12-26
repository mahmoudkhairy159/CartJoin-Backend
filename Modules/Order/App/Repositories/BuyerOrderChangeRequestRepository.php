<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Contracts\BuyerOrderChangeRequestRepositoryInterface;
use Modules\Order\App\Models\BuyerOrderChangeRequest;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderQuantityReduction;
use Modules\Order\App\Services\OrderQuantityReductionService;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;

final class BuyerOrderChangeRequestRepository extends CustomBaseRepository implements BuyerOrderChangeRequestRepositoryInterface
{
    public function model(): string
    {
        return BuyerOrderChangeRequest::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function ownedOrder(int $tenantId, int $buyerId, int $invoiceId, int $orderId): Order
    {
        return $this->ownedOrders(Order::query(), $tenantId, $buyerId)
            ->where('invoice_id', $invoiceId)->whereKey($orderId)->firstOrFail();
    }

    public function buyerPage(int $tenantId, int $buyerId, int $page): LengthAwarePaginator
    {
        return $this->requestPage($tenantId, $this->forBuyer($tenantId, $buyerId), $page);
    }

    public function buyerOrderPage(int $tenantId, int $buyerId, int $invoiceId, int $orderId, int $page): LengthAwarePaginator
    {
        $query = $this->forBuyer($tenantId, $buyerId)->where('order_id', $orderId)->where('invoice_id', $invoiceId);

        return $this->requestPage($tenantId, $query, $page);
    }

    public function staffOrderPage(int $tenantId, int $orderId, int $page): LengthAwarePaginator
    {
        return $this->requestPage($tenantId, $this->forOrder($tenantId, $orderId), $page);
    }

    public function lockedForReview(int $tenantId, int $orderId, int $requestId): BuyerOrderChangeRequest
    {
        return $this->forOrder($tenantId, $orderId)->lockForUpdate()->findOrFail($requestId);
    }

    private function requestPage(int $tenantId, Builder $query, int $page): LengthAwarePaginator
    {
        $results = $query->latest('id')->paginate(15, ['*'], 'page', max(1, $page));
        $this->loadOutcomes($tenantId, $results->items());

        return $results;
    }

    private function forBuyer(int $tenantId, int $buyerId): Builder
    {
        return $this->buyerScope($tenantId, $buyerId)
            ->whereHas('order', fn (Builder $orders) => $this->ownedOrders($orders, $tenantId, $buyerId)
                ->whereColumn('orders.invoice_id', 'buyer_order_change_requests.invoice_id'));
    }

    private function forOrder(int $tenantId, int $orderId): Builder
    {
        return BuyerOrderChangeRequest::where('tenant_id', $tenantId)->where('order_id', $orderId);
    }

    public function byKey(int $tenantId, int $buyerId, string $key): ?BuyerOrderChangeRequest
    {
        return $this->buyerScope($tenantId, $buyerId)->where('request_key', $key)->first();
    }

    public function record(array $attributes): BuyerOrderChangeRequest
    {
        return $this->requireStored(BuyerOrderChangeRequest::create($attributes));
    }

    public function recordDecision(BuyerOrderChangeRequest $receipt, array $attributes): void
    {
        $this->updateStoredModel($receipt, $attributes);
    }

    public function loadOutcomes(int $tenantId, iterable $requests): void
    {
        $rows = new Collection(is_array($requests) ? $requests : iterator_to_array($requests));
        $rows->load(['order' => fn ($query) => $query->where('tenant_id', $tenantId)->select('id', 'order_number')]);
        $ids = $rows->pluck('quantity_reduction_id')->filter()->unique();
        if ($ids->isEmpty()) {
            return;
        }

        $reductions = OrderQuantityReduction::where('tenant_id', $tenantId)->whereIn('id', $ids)
            ->get(['id', 'order_id', 'status'])->keyBy('id');
        $legs = Refund::query()->effectiveLegs()
            ->join('refund_commands as command', function ($join): void {
                $join->on('command.id', '=', 'refunds.refund_command_id')
                    ->on('command.tenant_id', '=', 'refunds.tenant_id')
                    ->on('command.order_id', '=', 'refunds.order_id');
            })
            ->where('refunds.tenant_id', $tenantId)->where('command.source_type', OrderQuantityReductionService::REFUND_SOURCE)
            ->whereIn('command.source_id', $ids)->whereNull('refunds.withdrawn_at')
            ->get(['command.source_id', 'refunds.order_id', 'refunds.status'])->groupBy('source_id');

        foreach ($rows as $request) {
            $reduction = $reductions->get($request->quantity_reduction_id);
            if ($reduction === null || (int) $reduction->order_id !== (int) $request->order_id) {
                continue;
            }

            $statuses = $legs->get($reduction->id, collect())->where('order_id', $request->order_id)->pluck('status');
            $total = $statuses->count();
            $settled = $statuses->filter(fn (RefundStatus $status): bool => $status === RefundStatus::SUCCEEDED)->count();
            $failed = $statuses->filter(fn (RefundStatus $status): bool => $status === RefundStatus::FAILED)->count();
            $request->setAttribute('amendment_outcome', [
                'id' => (int) $reduction->id,
                'status' => $reduction->status->wire(),
                'refund_status' => match (true) {
                    $total === 0 => 'not_started',
                    $settled === $total => 'settled',
                    $failed > 0 => 'attention',
                    $settled > 0 => 'partial',
                    default => 'pending',
                },
                'refund_counts' => ['total' => $total, 'settled' => $settled, 'failed' => $failed],
            ]);
        }
    }

    private function buyerScope(int $tenantId, int $buyerId): Builder
    {
        return BuyerOrderChangeRequest::where('tenant_id', $tenantId)->where('buyer_id', $buyerId);
    }

    private function ownedOrders(Builder $orders, int $tenantId, int $buyerId): Builder
    {
        return $orders->where('orders.tenant_id', $tenantId)->where('orders.user_id', $buyerId)
            ->whereHas('invoice', fn (Builder $invoice) => $invoice->where('invoices.tenant_id', $tenantId)
                ->where('invoices.user_id', $buyerId));
    }
}
