<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Order\App\Contracts\BuyerOrderChangeRequestRepositoryInterface;
use Modules\Order\App\Contracts\BuyerOrderChangeRequestServiceInterface;
use Modules\Order\App\Contracts\OrderQuantityReductionServiceInterface;
use Modules\Order\App\Contracts\OrderRepositoryInterface;
use Modules\Order\App\Enums\BuyerOrderChangeDecision;
use Modules\Order\App\Models\BuyerOrderChangeRequest;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Repositories\OrderQuantityReductionRepository;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Exceptions\InvalidRefundLineException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final readonly class BuyerOrderChangeRequestService implements BuyerOrderChangeRequestServiceInterface
{
    public function __construct(
        private TenantContextInterface $tenant,
        private OrderRepositoryInterface $orders,
        private BuyerOrderChangeRequestRepositoryInterface $requests,
        private OrderQuantityReductionServiceInterface $amendments,
        private OrderQuantityReductionRepository $reductions,
        private RefundServiceInterface $refunds,
    ) {}

    public function assertBuyerOrderVisible(int $buyerId, int $invoiceId, int $orderId): void
    {
        $this->requests->ownedOrder($this->tenantId(), $buyerId, $invoiceId, $orderId);
    }

    public function assertStaffOrderVisible(int $orderId): void
    {
        $this->orders->findScoped($this->tenantId(), $orderId);
    }

    public function forBuyer(int $buyerId, int $page): LengthAwarePaginator
    {
        $tenantId = $this->tenantId();

        return $this->paginate($tenantId, $this->requests->forBuyer($tenantId, $buyerId), $page);
    }

    public function forBuyerOrder(int $buyerId, int $invoiceId, int $orderId, int $page): array
    {
        $tenantId = $this->tenantId();
        $this->requests->ownedOrder($tenantId, $buyerId, $invoiceId, $orderId);
        $requests = $this->requests->forBuyer($tenantId, $buyerId)->where('order_id', $orderId)->where('invoice_id', $invoiceId);
        $eligible = DB::transaction(function () use ($tenantId, $buyerId, $invoiceId, $orderId): array {
            $order = $this->orders->lockedForMutation($tenantId, $orderId);
            $this->assertBuyerOwnership($order, $tenantId, $buyerId, $invoiceId);

            return $this->eligibleItems($order);
        }, 3);

        return ['requests' => $this->paginate($tenantId, $requests, $page), 'eligible_items' => $eligible];
    }

    public function submit(int $buyerId, int $invoiceId, int $orderId, array $command): array
    {
        $tenantId = $this->tenantId();
        $this->requests->ownedOrder($tenantId, $buyerId, $invoiceId, $orderId);
        $reason = trim($command['reason']);
        $key = strtolower($command['request_key']);
        $itemId = (int) $command['order_item_id'];
        $quantity = (int) $command['quantity'];
        $version = (int) $command['version'];

        [$receipt, $created] = DB::transaction(function () use ($tenantId, $buyerId, $invoiceId, $orderId, $reason, $key, $itemId, $quantity, $version): array {
            $order = $this->orders->lockedForMutation($tenantId, $orderId);
            $this->assertBuyerOwnership($order, $tenantId, $buyerId, $invoiceId);

            $existing = $this->requests->byKey($tenantId, $buyerId, $key);
            if ($existing !== null) {
                abort_unless((int) $existing->invoice_id === $invoiceId && (int) $existing->order_id === $orderId
                    && (int) $existing->order_item_id === $itemId && $existing->quantity === $quantity
                    && $existing->reason === $reason && $existing->version === $version,
                    409, __('order::buyer-requests.request-conflict'));

                return [$existing, false];
            }

            $order->items()->where('tenant_id', $tenantId)->whereKey($itemId)->firstOrFail();
            $this->amendments->assertEligible($order);
            $limits = $this->refundableQuantities($order, lock: true);
            abort_if($quantity > ($limits[$itemId] ?? 0), 422, __('order::amendments.quantity-unavailable'));

            return [$this->requests->record([
                'tenant_id' => $tenantId, 'buyer_id' => $buyerId, 'invoice_id' => $invoiceId, 'order_id' => $orderId,
                'order_item_id' => $itemId, 'quantity' => $quantity, 'reason' => $reason, 'version' => $version,
                'request_key' => $key, 'amendment_key' => (string) Str::uuid(), 'revision' => 1,
                'decision' => BuyerOrderChangeDecision::PENDING,
            ]), true];
        }, 3);

        $this->requests->loadOutcomes($tenantId, [$receipt]);

        return ['request' => $receipt, 'created' => $created];
    }

    public function forStaffOrder(int $orderId, int $page): LengthAwarePaginator
    {
        $tenantId = $this->tenantId();
        $this->orders->findScoped($tenantId, $orderId);

        return $this->paginate($tenantId, $this->requests->forOrder($tenantId, $orderId), $page);
    }

    public function review(int $orderId, int $requestId, int $actorId, array $command): BuyerOrderChangeRequest
    {
        $tenantId = $this->tenantId();
        $revision = (int) $command['revision'];
        $decision = $command['decision'] === 'approve' ? BuyerOrderChangeDecision::APPROVED : BuyerOrderChangeDecision::DECLINED;
        $reason = trim($command['reason'] ?? '');
        $reason = $reason === '' ? null : $reason;

        $receipt = DB::transaction(function () use ($tenantId, $orderId, $requestId, $actorId, $revision, $decision, $reason): BuyerOrderChangeRequest {
            $order = $this->orders->lockedForMutation($tenantId, $orderId);
            $receipt = $this->requests->forOrder($tenantId, $orderId)->lockForUpdate()->findOrFail($requestId);
            if ($receipt->decision !== BuyerOrderChangeDecision::PENDING) {
                abort_unless($receipt->revision === $revision + 1 && $receipt->decision === $decision
                    && (int) $receipt->reviewed_by_id === $actorId && $receipt->review_reason === $reason,
                    409, __('order::buyer-requests.review-conflict'));

                return $receipt;
            }
            abort_unless($receipt->revision === $revision, 409, __('order::buyer-requests.review-conflict'));

            $reduction = null;
            if ($decision === BuyerOrderChangeDecision::APPROVED) {
                abort_unless($receipt->buyer_id !== null && (int) $order->user_id === (int) $receipt->buyer_id
                    && (int) $order->invoice_id === (int) $receipt->invoice_id
                    && $order->invoice()->where('tenant_id', $tenantId)->where('user_id', $receipt->buyer_id)->exists(),
                    409, __('order::buyer-requests.ownership-changed'));
                try {
                    $reduction = $this->amendments->request($tenantId, $orderId, $actorId, [
                        'command_id' => $receipt->amendment_key,
                        'expected_revision' => $this->reductions->currentRevision($this->reductions->forOrder($tenantId, $orderId)),
                        'reason' => $reason ?? $receipt->reason,
                        'lines' => [['order_item_id' => (int) $receipt->order_item_id, 'quantity' => $receipt->quantity]],
                    ]);
                } catch (DomainException) {
                    abort(409, __('order::buyer-requests.pricing-review-needed'));
                }
            }

            $receipt->update([
                'decision' => $decision, 'revision' => $revision + 1, 'reviewed_by_id' => $actorId,
                'review_reason' => $reason, 'reviewed_at' => now(), 'quantity_reduction_id' => $reduction?->id,
            ]);

            return $receipt;
        }, 3);

        $this->requests->loadOutcomes($tenantId, [$receipt]);

        return $receipt;
    }

    private function eligibleItems(Order $order): array
    {
        try {
            $this->amendments->assertEligible($order);
        } catch (HttpExceptionInterface $error) {
            if ($error->getStatusCode() !== 409) {
                throw $error;
            }

            return [];
        }

        $eligible = [];
        foreach ($this->refundableQuantities($order) as $itemId => $quantity) {
            $eligible[] = ['order_item_id' => $itemId, 'max_quantity' => $quantity];
        }

        return $eligible;
    }

    private function refundableQuantities(Order $order, bool $lock = false): array
    {
        $items = $order->items()->where('tenant_id', $order->tenant_id)->orderBy('id')
            ->get(['id', 'variant_id', 'quantity', 'refunded_qty']);
        $remaining = $items->sum(fn ($item): int => max(0, (int) $item->quantity - (int) $item->refunded_qty));
        $lines = $items->filter(fn ($item): bool => $item->variant_id !== null && $item->quantity > $item->refunded_qty)
            ->map(fn ($item): array => ['order_item_id' => (int) $item->id, 'quantity' => min($remaining - 1, (int) $item->quantity - (int) $item->refunded_qty)])
            ->filter(fn (array $line): bool => $line['quantity'] > 0)->values()->all();
        if ($lines === []) {
            return [];
        }
        try {
            $paid = $this->refunds->refundableBalanceForLines($order, $lines, lockForUpdate: $lock);
        } catch (InvalidRefundLineException|DomainException) {
            return [];
        }

        return collect($paid['lines'])->mapWithKeys(fn (array $line): array => [(int) $line['order_item']->id => $line['quantity']])->all();
    }

    private function paginate(int $tenantId, Builder $query, int $page): LengthAwarePaginator
    {
        $results = $query->latest('id')->paginate(15, ['*'], 'page', max(1, $page));
        $this->requests->loadOutcomes($tenantId, $results->items());

        return $results;
    }

    private function assertBuyerOwnership(Order $order, int $tenantId, int $buyerId, int $invoiceId): void
    {
        abort_unless((int) $order->user_id === $buyerId && (int) $order->invoice_id === $invoiceId
            && $order->invoice()->where('tenant_id', $tenantId)->where('user_id', $buyerId)->exists(), 404);
    }

    private function tenantId(): int
    {
        $tenantId = $this->tenant->id();
        abort_if($tenantId === null, 404);

        return $tenantId;
    }
}
