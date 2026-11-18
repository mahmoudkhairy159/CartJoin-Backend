<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Repositories;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Shipping\App\Contracts\FulfillmentProjectionRepositoryInterface;
use Modules\Shipping\App\Enums\FulfillmentProjectionState;
use Modules\Shipping\App\Enums\PackingManifestState;
use Modules\Shipping\App\Models\FulfillmentProjectionRequest;
use Prettus\Repository\Eloquent\BaseRepository;

final class FulfillmentProjectionRepository extends BaseRepository implements FulfillmentProjectionRepositoryInterface
{
    public function model(): string
    {
        return FulfillmentProjectionRequest::class;
    }

    public function lockOrder(int $tenantId, int $orderId): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Fulfillment projection must retain store/order locks.');
        }
        if (! DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first()
            || ! DB::table('orders')->where('tenant_id', $tenantId)->where('id', $orderId)->lockForUpdate()->first()) {
            throw new ModelNotFoundException;
        }
    }

    public function request(int $tenantId, int $orderId): FulfillmentProjectionRequest
    {
        $request = $this->lockedRequest($tenantId, $orderId);
        if (! $request) {
            return FulfillmentProjectionRequest::create(['tenant_id' => $tenantId, 'order_id' => $orderId,
                'requested_generation' => 1, 'processed_generation' => 0, 'state' => FulfillmentProjectionState::PENDING,
                'attempts' => 0, 'available_at' => now(), 'blockers' => []]);
        }
        $request->fill(['requested_generation' => $request->requested_generation + 1,
            'state' => FulfillmentProjectionState::PENDING, 'attempts' => 0, 'available_at' => now(),
            'blockers' => [], 'last_error_class' => null])->save();

        return $request;
    }

    public function lockedRequest(int $tenantId, int $orderId): ?FulfillmentProjectionRequest
    {
        return FulfillmentProjectionRequest::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)->lockForUpdate()->first();
    }

    public function save(FulfillmentProjectionRequest $request, array $attributes): void
    {
        $request->fill($attributes)->save();
    }

    public function due(int $tenantId, int $afterId, int $limit = 200): Collection
    {
        return FulfillmentProjectionRequest::query()->where('tenant_id', $tenantId)->where('id', '>', $afterId)
            ->whereIn('state', [FulfillmentProjectionState::PENDING->value, FulfillmentProjectionState::BLOCKED->value, FulfillmentProjectionState::RETRY->value])
            ->where(fn ($q) => $q->whereNull('available_at')->orWhere('available_at', '<=', now()))
            ->orderBy('id')->limit(max(1, min(200, $limit)))->get(['id', 'tenant_id', 'order_id']);
    }

    public function unrequestedSeals(int $tenantId, int $afterId, int $limit = 200): Collection
    {
        return DB::table('shipment_fulfillment_manifests as manifest')->join('orders as owned', function ($join): void {
            $join->on('owned.id', '=', 'manifest.order_id')->on('owned.tenant_id', '=', 'manifest.tenant_id');
        })->leftJoin('shipment_fulfillment_projection_requests as projection', function ($join): void {
            $join->on('projection.order_id', '=', 'manifest.order_id')->on('projection.tenant_id', '=', 'manifest.tenant_id');
        })->where('manifest.tenant_id', $tenantId)->where('manifest.id', '>', $afterId)
            ->where('manifest.status', PackingManifestState::SEALED->value)
            ->whereColumn('manifest.revision', 'manifest.sealed_revision')->whereNull('projection.id')
            ->whereIn('owned.status', [OrderStatusCode::CONFIRMED->value,
                OrderStatusCode::PROCESSING->value, OrderStatusCode::SHIPPED->value])
            ->orderBy('manifest.id')->limit(max(1, min(200, $limit)))->get(['manifest.id', 'manifest.order_id']);
    }
}
