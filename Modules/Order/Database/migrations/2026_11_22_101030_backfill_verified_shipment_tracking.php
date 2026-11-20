<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Shipping\App\Enums\ShipmentEvidenceSource;
use Modules\Shipping\App\Enums\ShipmentStatus;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('shipments as parcel')
            ->join('orders as parent', function ($join): void {
                $join->on('parent.id', '=', 'parcel.order_id')->on('parent.tenant_id', '=', 'parcel.tenant_id');
                $join->whereRaw('(parent.vendor_id = parcel.vendor_id OR (parent.vendor_id IS NULL AND parcel.vendor_id IS NULL))');
            })
            ->whereNull('parcel.verified_status')->whereNull('parcel.voided_at')->where('parent.status', '!=', 'cancelled')
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('shipment_fulfillment_evidence as proof')
                ->whereColumn('proof.shipment_id', 'parcel.id')->where('proof.is_test', 0))
            ->select(['parcel.id', 'parcel.tenant_id', 'parcel.order_id'])
            ->selectRaw('COALESCE(parent.placed_at, parent.created_at) as ordered_at')
            ->chunkById(200, function (Collection $parcels): void {
                $facts = DB::table('shipment_fulfillment_evidence')->whereIn('shipment_id', $parcels->pluck('id'))
                    ->where('is_test', 0)->whereIn('status', [4, 5, 6, 7])
                    ->whereIn('source', [ShipmentEvidenceSource::AUTHENTICATED_CARRIER->value, ShipmentEvidenceSource::STORE_CONFIRMATION->value])
                    ->orderBy('occurred_at')->orderBy('status')->orderBy('id')
                    ->get(['tenant_id', 'order_id', 'shipment_id', 'status', 'occurred_at'])->groupBy('shipment_id');
                foreach ($parcels as $parcel) {
                    $this->restoreProjection($parcel, $facts->get($parcel->id, collect()));
                }
            }, 'parcel.id', 'id');
    }

    private function restoreProjection(object $parcel, Collection $facts): void
    {
        $status = null;
        $occurredAt = null;
        $now = now('UTC')->toDateTimeString();
        foreach ($facts as $fact) {
            if ($fact->tenant_id !== $parcel->tenant_id || $fact->order_id !== $parcel->order_id
                || $parcel->ordered_at === null || $fact->occurred_at < $parcel->ordered_at || $fact->occurred_at > $now) {
                return;
            }
            $next = ShipmentStatus::from((int) $fact->status);
            if ($next === $status) {
                continue;
            }
            if ($status !== null && ! $status->canAdvanceTo($next)) {
                return;
            }
            $status = $next;
            $occurredAt = $fact->occurred_at;
        }

        if ($status !== null) {
            DB::table('shipments')->where('id', $parcel->id)->where('tenant_id', $parcel->tenant_id)
                ->where('order_id', $parcel->order_id)->whereNull('verified_status')->whereNull('voided_at')
                ->update(['verified_status' => $status->value, 'verified_status_at' => $occurredAt]);
        }
    }

    public function down(): void
    {
        // The Shipping schema migration owns the cache columns. Keep projections
        // when rolling this back because later observations may have confirmed them.
    }
};
