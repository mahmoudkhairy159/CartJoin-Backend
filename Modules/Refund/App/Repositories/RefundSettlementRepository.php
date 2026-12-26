<?php

declare(strict_types=1);

namespace Modules\Refund\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Refund\App\Contracts\RefundSettlementRepositoryInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundCommand;
use Modules\Refund\App\Models\RefundEvent;
use Modules\Refund\App\Models\RefundStatusHistory;
use RuntimeException;

final class RefundSettlementRepository implements RefundSettlementRepositoryInterface
{
    public function lockFinanceScope(int $tenantId): void
    {
        abort_if(DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first() === null, 404);
    }

    public function current(Refund $refund, bool $lock = false): ?Refund
    {
        return $this->legQuery($refund, $lock)->first();
    }

    public function requireCurrent(Refund $refund, bool $lock = false): Refund
    {
        return $this->legQuery($refund, $lock)->firstOrFail();
    }

    private function legQuery(Refund $refund, bool $lock): Builder
    {
        return Refund::query()->where('tenant_id', $refund->tenant_id)->whereKey($refund->id)
            ->where('order_id', $refund->order_id)
            ->when($lock, fn ($query) => $query->lockForUpdate());
    }

    public function updateLeg(Refund $refund, array $changes): void
    {
        if (! $refund->update($changes)) {
            throw new RuntimeException('Failed to update Refund.');
        }
    }

    public function recordCommand(array $attributes): RefundCommand
    {
        $command = RefundCommand::create($attributes);
        if (! $command->exists) {
            throw new RuntimeException('Failed to persist RefundCommand.');
        }

        return $command;
    }

    public function recordLine(Refund $refund, array $attributes): void
    {
        if (! $refund->items()->create($attributes)->exists) {
            throw new RuntimeException('Failed to persist RefundItem.');
        }
    }

    public function recordHistory(Refund $refund, array $attributes): void
    {
        if (! RefundStatusHistory::create([
            'refund_id' => $refund->id,
            'tenant_id' => $refund->tenant_id,
            'created_at' => now(),
        ] + $attributes)->exists) {
            throw new RuntimeException('Failed to persist RefundStatusHistory.');
        }
    }

    public function recordEvent(Refund $refund, string $eventType, array $payload): void
    {
        if (! RefundEvent::create([
            'tenant_id' => $refund->tenant_id,
            'refund_id' => $refund->id,
            'event_type' => $eventType,
            'payload' => $payload,
            'created_at' => now(),
        ])->exists) {
            throw new RuntimeException('Failed to persist RefundEvent.');
        }
    }

    public function commandByKey(int $tenantId, string $key): ?RefundCommand
    {
        return RefundCommand::query()->where('tenant_id', $tenantId)->where('idempotency_key', $key)->first();
    }

    public function commandFor(Refund $refund): ?RefundCommand
    {
        return $refund->command()->where('tenant_id', $refund->tenant_id)->where('order_id', $refund->order_id)->first();
    }

    public function effectiveLegs(RefundCommand $command): array
    {
        return $command->refunds()->where('tenant_id', $command->tenant_id)->where('order_id', $command->order_id)
            ->effectiveLegs()->get()->all();
    }

    public function uncertainAmounts(Refund $refund): Collection
    {
        return Refund::query()->where('tenant_id', $refund->tenant_id)->where('payment_id', $refund->payment_id)
            ->where('id', '!=', $refund->id)->where('status', RefundStatus::PENDING)
            ->whereNotNull('dispatch_started_at')->whereNull('provider_refund_id')->pluck('amount');
    }

    public function referenceInUse(Refund $refund, string $reference): bool
    {
        return Refund::query()->where('tenant_id', $refund->tenant_id)
            ->where('payment_id', $refund->payment_id)->where('id', '!=', $refund->id)
            ->where('provider_refund_id', $reference)->exists();
    }

    public function hasReplacement(Refund $refund, bool $lock = false): bool
    {
        return $this->retryQuery($refund)->when($lock, fn ($query) => $query->lockForUpdate())->exists();
    }

    public function replacementFor(Refund $refund): ?Refund
    {
        return $this->retryQuery($refund)->where('order_id', $refund->order_id)->first();
    }

    private function retryQuery(Refund $refund): Builder
    {
        return Refund::query()->where('tenant_id', $refund->tenant_id)->where('retry_of_refund_id', $refund->id);
    }

    public function orderedLines(Refund $refund): Collection
    {
        return $refund->items()->orderBy('order_item_id')->get();
    }

    public function unknownInquiries(Refund $refund): int
    {
        return RefundEvent::query()->where('tenant_id', $refund->tenant_id)
            ->where('refund_id', $refund->id)->where('event_type', 'refund.inquiry_unknown')->count();
    }

    public function sourceLegs(int $tenantId, int $orderId, string $sourceType, int $sourceId): Collection
    {
        $commands = RefundCommand::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->where('source_type', $sourceType)->where('source_id', $sourceId)->select('id');

        return Refund::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->whereIn('refund_command_id', $commands)
            ->withExists(['events as has_failure_event' => fn ($events) => $events
                ->where('tenant_id', $tenantId)->where('event_type', 'refund.failed')])->get();
    }
}
