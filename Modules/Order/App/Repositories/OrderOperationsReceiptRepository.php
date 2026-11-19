<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Admin\App\Models\Admin;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Cart\App\Contracts\CohortClaimFactsReadInterface;
use Modules\Order\App\Contracts\OrderOperationsReceiptRepositoryInterface;
use Modules\Order\App\Enums\OrderOperationsActor;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderOperationsPlacement;
use Modules\Order\App\Models\OrderStatusHistory;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Modules\VendorAdmin\App\Models\VendorAdmin;

final class OrderOperationsReceiptRepository extends CustomBaseRepository implements OrderOperationsReceiptRepositoryInterface
{
    public function model(): string
    {
        return OrderOperationsPlacement::class;
    }

    public function hasPlacement(int $tenantId, int $orderId): bool
    {
        return ! Schema::hasTable('order_operations_placements') || DB::table('order_operations_placements')->where('tenant_id', $tenantId)->where('order_id', $orderId)->exists();
    }

    public function bindInvoice(int $tenantId, array $orderIds, int $invoiceId, callable $ownsPlacement): void
    {
        if (! Schema::hasTable('order_operations_invoice_bindings')) {
            return;
        }
        foreach (array_unique($orderIds) as $orderId) {
            $existing = DB::table('order_operations_invoice_bindings')->where('tenant_id', $tenantId)->where('order_id', $orderId)->first();
            if ($existing !== null) {
                abort_unless((int) $existing->invoice_id === $invoiceId, 409);

                continue;
            }
            $proven = $ownsPlacement((int) $orderId);
            $placed = DB::table('order_operations_placements')->where('tenant_id', $tenantId)->where('order_id', $orderId)->first();
            // Legacy orders remain financially issuable, but do not gain invented placement history.
            if ($placed === null) {
                continue;
            }
            abort_unless($placed->invoice_id === null || (int) $placed->invoice_id === $invoiceId, 409);
            abort_unless(DB::table('orders')->where('tenant_id', $tenantId)->where('id', $orderId)->where('invoice_id', $invoiceId)->exists(), 409);
            DB::table('order_operations_invoice_bindings')->insert(['tenant_id' => $tenantId, 'order_id' => $orderId,
                'invoice_id' => $invoiceId, 'is_proven' => (int) $proven, 'recorded_at' => now()->utc()->toDateTimeString()]);
        }
    }

    public function retainPlacement(Order $order): void
    {
        if (! Schema::hasTable('order_operations_placements')) {
            return;
        }
        $recordedAt = CarbonImmutable::now('UTC');
        $placedAt = $order->placed_at?->copy()->utc();
        if ($placedAt?->gt($recordedAt)) {
            $placedAt = null;
        }
        DB::table('order_operations_placements')->insertOrIgnore([
            'tenant_id' => $order->tenant_id, 'order_id' => $order->id,
            'vendor_id' => $order->vendor_id, 'invoice_id' => $order->invoice_id, 'user_id' => $order->user_id,
            'initial_status' => OrderStatusCode::fromWire($order->status->value)->value,
            'is_test' => (int) config('reports.operations_source_is_test', false),
            'occurred_at' => $placedAt?->toDateTimeString(),
            'recorded_at' => $recordedAt->toDateTimeString(),
        ]);
    }

    public function retainHistory(OrderStatusHistory $history, bool $system, bool $checkedNoHandoff): void
    {
        if (! Schema::hasTable('order_operations_lifecycle')) {
            return;
        }
        $order = DB::table('orders')->where('tenant_id', $history->tenant_id)->where('id', $history->order_id)->first();
        if ($order === null) {
            throw new \LogicException('Operational history must belong to its producer order.');
        }
        $status = $this->status($history->to_status);
        if ($status === null) {
            throw new \LogicException('Operational history has an invalid lifecycle status.');
        }
        $physical = $history->fulfillment_receipt_id === null ? null : DB::table('order_fulfillment_receipts')
            ->where('tenant_id', $history->tenant_id)->where('order_id', $history->order_id)
            ->where('id', $history->fulfillment_receipt_id)->first();
        if ($history->fulfillment_receipt_id !== null && ($physical === null || (int) $physical->target_status !== $status->value)) {
            throw new \LogicException('Physical lifecycle must match its immutable producer receipt.');
        }
        // Physical stages may intentionally have unknown occurrence. Never substitute recording time.
        $occurred = $physical !== null ? $physical->occurred_at
            : ($history->occurred_at?->utc()->toDateTimeString() ?? $history->created_at?->utc()->toDateTimeString());
        DB::table('order_operations_lifecycle')->insertOrIgnore([
            'tenant_id' => $history->tenant_id, 'order_id' => $history->order_id,
            'history_id' => $history->id, 'from_status' => $this->status($history->from_status)?->value,
            'status' => $status->value, 'actor_kind' => $this->actor($history, $order, $system)->value,
            'handoff_checked_none' => (int) ($checkedNoHandoff && $status === OrderStatusCode::CANCELLED),
            'is_test' => (int) ($physical?->is_test ?? $history->is_test ?? false),
            'fulfillment_receipt_id' => $physical?->id,
            'occurred_at' => $occurred, 'recorded_at' => CarbonImmutable::now('UTC')->toDateTimeString(),
        ]);
    }

    public function confirmation(int $tenantId, int $orderId, CarbonImmutable $confirmedAt): ?array
    {
        if (! Schema::hasTable('order_operations_lifecycle')) {
            return null;
        }
        $p = DB::table('order_operations_placements')->where('tenant_id', $tenantId)->where('order_id', $orderId)->first();
        $f = DB::table('order_operations_lifecycle')->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->where('status', OrderStatusCode::CONFIRMED->value)->orderBy('id')->first();
        if ($p === null || $f === null || $p->occurred_at === null || (int) $p->initial_status !== OrderStatusCode::PENDING->value || $f->occurred_at === null
            || ! CarbonImmutable::parse($f->occurred_at, 'UTC')->equalTo($confirmedAt)
            || CarbonImmutable::parse($f->occurred_at, 'UTC')->lt(CarbonImmutable::parse($p->occurred_at, 'UTC'))
            || CarbonImmutable::parse($f->occurred_at, 'UTC')->gt(CarbonImmutable::parse($f->recorded_at, 'UTC'))
            || CarbonImmutable::parse($f->recorded_at, 'UTC')->isFuture()) {
            return null;
        }
        $prefix = DB::table('order_operations_lifecycle')->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->where('id', '<=', $f->id)->orderBy('id')->limit(201)->get();
        if ($prefix->count() > 200 || (int) $prefix->last()?->id !== (int) $f->id) {
            return null;
        }
        $state = OrderStatusCode::PENDING->value;
        foreach ($prefix as $fact) {
            if ((int) $fact->from_status !== $state) {
                return null;
            }
            $state = (int) $fact->status;
        }

        return ['tenant_id' => $tenantId, 'order_id' => $orderId,
            'vendor_id' => $p->vendor_id === null ? null : (int) $p->vendor_id,
            'fact_id' => (int) $f->id, 'recorded_at' => $f->recorded_at, 'occurred_at' => $f->occurred_at];
    }

    public function confirmationCoverage(?int $tenantId, ?int $vendorId, CarbonImmutable $asOf): array
    {
        $cutoff = $asOf->utc()->format('Y-m-d H:i:s');
        $rollout = DB::table('order_operations_rollout')->where('id', 1)->value('recorded_at');
        $legacy = DB::table('order_operations_legacy_scopes')->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->where('orders', '>', 0)->where('recorded_at', '<', $cutoff)->exists();
        $confirmed = DB::table('order_operations_placements as p')->join('order_operations_lifecycle as f', function ($join): void {
            $join->on('f.tenant_id', '=', 'p.tenant_id')->on('f.order_id', '=', 'p.order_id');
        })->whereNotNull('p.vendor_id')->when($tenantId !== null, fn ($q) => $q->where('p.tenant_id', $tenantId))
            ->when($vendorId !== null, fn ($q) => $q->where('p.vendor_id', $vendorId))
            ->where('p.recorded_at', '<', $cutoff)->where('f.recorded_at', '<', $cutoff)
            ->where('f.status', OrderStatusCode::CONFIRMED->value)->where('f.occurred_at', '<', $cutoff)->distinct()->count('p.order_id');

        return ['rollout_at' => $rollout, 'legacy_scope_unresolved' => $legacy,
            'source_started' => $rollout !== null && CarbonImmutable::parse($rollout, 'UTC')->lt($asOf),
            'confirmed_orders' => $confirmed];
    }

    private function status(mixed $value): ?OrderStatusCode
    {
        return is_numeric($value) ? OrderStatusCode::tryFrom((int) $value) : OrderStatusCode::tryFromWire($value);
    }

    private function actor(OrderStatusHistory $history, object $order, bool $system): OrderOperationsActor
    {
        if ($system && $history->changed_by_type === 'system' && $history->changed_by_id === null) {
            return OrderOperationsActor::SYSTEM;
        }
        $id = (int) $history->changed_by_id;
        $original = DB::table('order_operations_placements')->where('tenant_id', $order->tenant_id)->where('order_id', $order->id)->first();
        $class = Relation::getMorphedModel((string) $history->changed_by_type) ?? $history->changed_by_type;
        if ($id <= 0) {
            return OrderOperationsActor::UNKNOWN;
        }

        return match (true) {
            $class === Admin::class && DB::table('admins')->where('id', $id)->exists() => OrderOperationsActor::PLATFORM,
            $class === TenantAdmin::class && DB::table('tenant_admins')->where('id', $id)->where('tenant_id', $order->tenant_id)->exists() => OrderOperationsActor::TENANT,
            $class === VendorAdmin::class && $original?->vendor_id !== null && DB::table('vendor_admins')->where('id', $id)->where('vendor_id', $original->vendor_id)->exists() => OrderOperationsActor::VENDOR,
            $class === User::class && $this->customerActor($original, $order, $id) => OrderOperationsActor::CUSTOMER,
            default => OrderOperationsActor::UNKNOWN,
        };
    }

    private function customerActor(?object $original, object $order, int $id): bool
    {
        if ($original === null || (int) $order->user_id !== $id || ! DB::table('users')->where('id', $id)->exists()) {
            return false;
        }
        if ((int) $original->user_id === $id) {
            return true;
        }
        $now = CarbonImmutable::now('UTC');
        $boundary = $now->format($now->micro === 0 ? 'Y-m-d H:i:s' : 'Y-m-d H:i:s.u');
        $claim = app(CohortClaimFactsReadInterface::class)->owner((int) $order->tenant_id, (int) $order->id, $boundary);

        return $claim !== null && (int) $claim['guest_user_id'] === (int) $original->user_id && (int) $claim['buyer_user_id'] === $id;
    }
}
