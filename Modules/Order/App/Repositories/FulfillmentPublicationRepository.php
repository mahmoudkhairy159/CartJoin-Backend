<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Order\App\Contracts\FulfillmentPublicationRepositoryInterface;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderFulfillmentReceipt;
use Prettus\Repository\Eloquent\BaseRepository;

final class FulfillmentPublicationRepository extends BaseRepository implements FulfillmentPublicationRepositoryInterface
{
    public function model(): string
    {
        return OrderFulfillmentReceipt::class;
    }

    public function claim(int $tenantId, int $receiptId): ?array
    {
        return DB::transaction(function () use ($tenantId, $receiptId): ?array {
            $row = DB::table('order_fulfillment_publications')->where('tenant_id', $tenantId)->where('receipt_id', $receiptId)
                ->whereNull('completed_at')->where('attempts', '<', 5)
                ->where(fn ($q) => $q->whereNull('available_at')->orWhere('available_at', '<=', now()))
                ->where(fn ($q) => $q->whereNull('lease_until')->orWhere('lease_until', '<=', now()))->lockForUpdate()->first();
            if (! $row) {
                return null;
            }
            $receipt = OrderFulfillmentReceipt::query()->where('tenant_id', $tenantId)->where('order_id', $row->order_id)->findOrFail($receiptId);
            $order = Order::query()->where('tenant_id', $tenantId)->findOrFail($row->order_id);
            $token = (string) Str::uuid();
            DB::table('order_fulfillment_publications')->where('id', $row->id)->where('tenant_id', $tenantId)
                ->update(['lease_token' => $token, 'lease_until' => now()->addMinutes(5), 'attempts' => $row->attempts + 1, 'updated_at' => now()]);

            return ['token' => $token, 'receipt' => $receipt, 'order' => $order,
                'status_pending' => $row->status_published_at === null, 'delivery_pending' => $row->delivery_published_at === null];
        }, 3);
    }

    public function mark(int $tenantId, int $receiptId, string $token, string $step): bool
    {
        if (! in_array($step, ['status_published_at', 'delivery_published_at'], true)) {
            throw new \InvalidArgumentException('Unknown fulfillment publication step.');
        }

        return DB::table('order_fulfillment_publications')->where('tenant_id', $tenantId)->where('receipt_id', $receiptId)
            ->where('lease_token', $token)->whereNull('completed_at')->update([$step => now(), 'updated_at' => now()]) === 1;
    }

    public function complete(int $tenantId, int $receiptId, string $token): void
    {
        DB::table('order_fulfillment_publications')->where('tenant_id', $tenantId)->where('receipt_id', $receiptId)
            ->where('lease_token', $token)->update(['completed_at' => now(), 'lease_token' => null,
                'lease_until' => null, 'available_at' => null, 'last_error_class' => null, 'updated_at' => now()]);
    }

    public function fail(int $tenantId, int $receiptId, string $token, string $errorClass): void
    {
        DB::transaction(function () use ($tenantId, $receiptId, $token, $errorClass): void {
            $row = DB::table('order_fulfillment_publications')->where('tenant_id', $tenantId)->where('receipt_id', $receiptId)
                ->where('lease_token', $token)->whereNull('completed_at')->lockForUpdate()->first();
            if ($row) {
                DB::table('order_fulfillment_publications')->where('id', $row->id)->where('tenant_id', $tenantId)
                    ->update(['lease_token' => null, 'lease_until' => null, 'last_error_class' => $errorClass,
                        'available_at' => $row->attempts >= 5 ? null : now()->addSeconds(min(900, 30 * (2 ** $row->attempts))), 'updated_at' => now()]);
            }
        }, 3);
    }

    public function due(int $tenantId, int $afterId, int $limit = 200): Collection
    {
        return DB::table('order_fulfillment_publications')->where('tenant_id', $tenantId)->where('id', '>', $afterId)
            ->whereNull('completed_at')->where('attempts', '<', 5)
            ->where(fn ($q) => $q->whereNull('available_at')->orWhere('available_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('lease_until')->orWhere('lease_until', '<=', now()))
            ->orderBy('id')->limit(max(1, min(200, $limit)))->get(['id', 'receipt_id']);
    }
}
