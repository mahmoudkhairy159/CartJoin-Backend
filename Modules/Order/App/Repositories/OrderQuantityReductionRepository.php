<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Contracts\OrderQuantityReductionRepositoryInterface;
use Modules\Order\App\Enums\OrderQuantityReductionStatus;
use Modules\Order\App\Models\OrderQuantityReduction;

final class OrderQuantityReductionRepository extends CustomBaseRepository implements OrderQuantityReductionRepositoryInterface
{
    public function model(): string
    {
        return OrderQuantityReduction::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    private function forOrder(int $tenantId, int $orderId): Builder
    {
        return OrderQuantityReduction::query()->where('tenant_id', $tenantId)->where('order_id', $orderId);
    }

    private function open(int $tenantId, int $orderId): Builder
    {
        return $this->forOrder($tenantId, $orderId)->whereIn('status', [
            OrderQuantityReductionStatus::PENDING->value, OrderQuantityReductionStatus::ATTENTION->value,
        ]);
    }

    public function hasOpen(int $tenantId, int $orderId, ?int $receiptId = null): bool
    {
        return $this->open($tenantId, $orderId)->when($receiptId !== null, fn ($query) => $query->whereKey($receiptId))->exists();
    }

    public function ordersWithOpen(int $tenantId, array $orderIds): array
    {
        return OrderQuantityReduction::query()->where('tenant_id', $tenantId)->whereIn('order_id', $orderIds)
            ->whereIn('status', [OrderQuantityReductionStatus::PENDING->value, OrderQuantityReductionStatus::ATTENTION->value])
            ->distinct()->pluck('order_id')->map(static fn ($id): int => (int) $id)->all();
    }

    public function matchesPending(int $tenantId, int $orderId, int $receiptId): bool
    {
        return $this->forOrder($tenantId, $orderId)->whereKey($receiptId)
            ->where('status', OrderQuantityReductionStatus::PENDING->value)->exists();
    }

    public function currentRevision(int $tenantId, int $orderId): int
    {
        $history = $this->forOrder($tenantId, $orderId);

        return max((int) (clone $history)->max('revision'), (int) $history->max('abandoned_revision'));
    }

    public function history(int $tenantId, int $orderId): Collection
    {
        return $this->forOrder($tenantId, $orderId)->orderByDesc('revision')->limit(50)->get();
    }

    public function byCommand(int $tenantId, int $orderId, string $commandId): ?OrderQuantityReduction
    {
        return $this->forOrder($tenantId, $orderId)->where('command_id', $commandId)->first();
    }

    public function record(int $tenantId, int $orderId, int $actorId, array $attributes): OrderQuantityReduction
    {
        return $this->requireStored(OrderQuantityReduction::query()->create([
            'tenant_id' => $tenantId, 'order_id' => $orderId, 'actor_id' => $actorId,
        ] + $attributes));
    }

    public function lockedReceipt(int $tenantId, int $orderId, int $receiptId): OrderQuantityReduction
    {
        return $this->forOrder($tenantId, $orderId)->lockForUpdate()->findOrFail($receiptId);
    }

    public function usedAbandonCommand(int $tenantId, int $orderId, string $commandId): bool
    {
        return $this->forOrder($tenantId, $orderId)->where('abandon_command_id', $commandId)->exists();
    }

    public function markAbandoned(OrderQuantityReduction $receipt, string $commandId, int $actorId, int $revision, string $reason): void
    {
        $this->updateStoredModel($receipt, [
            'status' => OrderQuantityReductionStatus::ABANDONED, 'retry_at' => null,
            'abandon_command_id' => $commandId, 'abandoned_by_id' => $actorId,
            'abandoned_revision' => $revision, 'abandoned_reason' => $reason, 'abandoned_at' => now(),
        ]);
    }

    public function due(int $tenantId, ?int $receiptId): Collection
    {
        return OrderQuantityReduction::query()->where('tenant_id', $tenantId)
            ->where('status', OrderQuantityReductionStatus::PENDING->value)
            ->where('retry_at', '<=', now())->when($receiptId !== null, fn ($query) => $query->whereKey($receiptId))
            ->orderBy('retry_at')->orderBy('id')->limit(50)->get();
    }

    public function requeueOpen(int $tenantId, int $orderId, int $receiptId): void
    {
        $this->open($tenantId, $orderId)->whereKey($receiptId)->update([
            'status' => OrderQuantityReductionStatus::PENDING->value, 'retry_at' => now(),
        ]);
    }

    private function pending(OrderQuantityReduction $receipt): Builder
    {
        return $this->forOrder((int) $receipt->tenant_id, (int) $receipt->order_id)->whereKey($receipt->id)
            ->where('status', OrderQuantityReductionStatus::PENDING->value);
    }

    public function deferPending(OrderQuantityReduction $receipt, DateTimeInterface $retryAt): void
    {
        $this->pending($receipt)->update(['retry_at' => $retryAt]);
    }

    public function flagPending(OrderQuantityReduction $receipt): void
    {
        $this->pending($receipt)->update(['status' => OrderQuantityReductionStatus::ATTENTION->value, 'retry_at' => null]);
    }

    public function lockedPending(OrderQuantityReduction $receipt): ?OrderQuantityReduction
    {
        return $this->pending($receipt)->lockForUpdate()->first();
    }

    public function markSettled(OrderQuantityReduction $receipt): void
    {
        $this->updateStoredModel($receipt, ['status' => OrderQuantityReductionStatus::SETTLED, 'settled_at' => now(), 'retry_at' => null]);
    }
}
