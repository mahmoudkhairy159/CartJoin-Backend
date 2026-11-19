<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Shipping\App\Contracts\HistoricalDispatchRepositoryInterface;
use Modules\Shipping\App\Models\ShipmentFulfillmentEvent;
use Prettus\Repository\Eloquent\BaseRepository;

final class HistoricalDispatchRepository extends BaseRepository implements HistoricalDispatchRepositoryInterface
{
    public function model(): string
    {
        return ShipmentFulfillmentEvent::class;
    }

    public function forOrder(int $tenantId, int $orderId, CarbonImmutable $knowledgeAsOf): array
    {
        if (! Schema::hasTable('shipment_fulfillment_events') || ! Schema::hasTable('shipment_fulfillment_evidence')) {
            return ['complete' => false, 'events' => [], 'evidence' => []];
        }
        $cutoff = $knowledgeAsOf->utc()->format($knowledgeAsOf->micro === 0 ? 'Y-m-d H:i:s' : 'Y-m-d H:i:s.u');
        // Packing event occurrence is the server recording clock stamped by PackingManifestService,
        // unlike carrier evidence's separate physical occurrence and observation clocks.
        $events = DB::table('shipment_fulfillment_events')->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->where('occurred_at', '<', $cutoff)->orderBy('id')->limit(201)->get();
        $evidence = DB::table('shipment_fulfillment_evidence')->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->where('recorded_at', '<', $cutoff)->orderBy('id')->limit(2001)->get();

        return ['complete' => $events->count() <= 200 && $evidence->count() <= 2000,
            'events' => $events->map(fn ($row) => [
                'id' => (int) $row->id, 'tenant_id' => (int) $row->tenant_id, 'order_id' => (int) $row->order_id,
                'manifest_id' => (int) $row->manifest_id, 'action' => (int) $row->action, 'result_revision' => (int) $row->result_revision,
                'snapshot' => json_decode((string) $row->snapshot, true), 'recorded_at' => $row->occurred_at,
            ])->all(),
            'evidence' => $evidence->map(fn ($row) => [
                'id' => (int) $row->id, 'tenant_id' => (int) $row->tenant_id, 'order_id' => (int) $row->order_id,
                'shipment_id' => (int) $row->shipment_id, 'source' => (int) $row->source, 'status' => (int) $row->status,
                'is_test' => (bool) $row->is_test, 'payload_hash' => $row->payload_hash, 'occurred_at' => $row->occurred_at,
                'recorded_at' => $row->recorded_at, 'actor_type' => $row->actor_type === null ? null : (int) $row->actor_type,
                'actor_id' => $row->actor_id === null ? null : (int) $row->actor_id, 'explanation' => $row->explanation,
            ])->all()];
    }
}
