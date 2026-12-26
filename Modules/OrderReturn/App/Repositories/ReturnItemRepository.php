<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\OrderReturn\App\Contracts\ReturnItemRepositoryInterface;
use Modules\OrderReturn\App\Models\ReturnItem;
use Modules\OrderReturn\App\Models\ReturnRequest;

class ReturnItemRepository extends CustomBaseRepository implements ReturnItemRepositoryInterface
{
    public function model(): string
    {
        return ReturnItem::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function create(array $data): ReturnItem
    {
        $record = parent::createOne($data);
        if (! $record instanceof ReturnItem || ! $record->exists) {
            throw new \RuntimeException('Failed to persist ReturnItem.');
        }

        return $record;
    }

    /**
     * BaseRepository::updateOne() returns a bool (false when the write
     * failed), not the model — returning it straight through from a method
     * typed `: ReturnItem` raised
     * "Return value must be of type ReturnItem, false returned" and turned
     * every update into a 500. The row is re-read and returned; a failed
     * write raises instead of silently reporting success.
     */
    public function update(array $data, $id): ReturnItem
    {
        if (parent::updateOne($data, (int) $id) === false) {
            throw new \RuntimeException('Failed to update ReturnItem ['.$id.'].');
        }

        return $this->applyTenantPredicate(ReturnItem::query())->findOrFail((int) $id);
    }

    /** @return Collection<int, ReturnItem> */
    public function ownedByVendor(int $returnRequestId, int $orderId, int $vendorId, int $tenantId): Collection
    {
        return ReturnItem::where('return_request_id', $returnRequestId)
            ->whereIn('order_item_id', self::frozenOrderLines($orderId, $vendorId, $tenantId))
            ->get();
    }

    public static function frozenOrderLines(int $orderId, int $vendorId, int $tenantId): Builder
    {
        return DB::table('order_items')->select('id')
            ->where('order_id', $orderId)->where('tenant_id', $tenantId)->where('vendor_id', $vendorId);
    }

    public function orderLines(Order $order, bool $products = false): Collection
    {
        return OrderItem::query()->where('tenant_id', $order->tenant_id)->where('order_id', $order->id)
            ->when($products, fn ($query) => $query->with(['product' => fn ($product) => $product->where('products.tenant_id', $order->tenant_id)]))
            ->get()->keyBy('id');
    }

    public function legacyDeliveryTime(Order $order): ?string
    {
        return DB::table('order_status_history')
            ->where('order_id', $order->id)
            ->where('tenant_id', $order->tenant_id)
            ->where('to_status', OrderStatus::DELIVERED->value)
            ->where(fn ($query) => $query->whereNull('is_test')->orWhere('is_test', 0))
            ->where('created_at', '<=', now())
            ->max('created_at');
    }

    public function intakeLines(ReturnRequest $return, bool $receivedOnly = false, bool $lock = false): Collection
    {
        $items = $return->items()->orderBy('id')
            ->when($receivedOnly, fn ($query) => $query->where('quantity_received', '>', 0))
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->with(['orderItem' => fn ($line) => $line->where('tenant_id', $return->tenant_id)
                ->where('order_id', $return->order_id)->select(['id', 'variant_id'])])->get();

        foreach ($items as $item) {
            if (! $item->orderItem || ($item->variant_id !== null && (int) $item->variant_id !== (int) $item->orderItem->variant_id)) {
                throw new ModelNotFoundException;
            }
        }

        return $items;
    }
}
