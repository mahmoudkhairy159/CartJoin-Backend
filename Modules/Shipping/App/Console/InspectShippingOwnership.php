<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class InspectShippingOwnership extends Command
{
    protected $signature = 'shipping:inspect-ownership {--limit=50 : Maximum groups or records to display per section}';

    protected $description = 'Report invalid shipment ownership and repeated tracking references before deployment';

    public function handle(): int
    {
        $limit = (int) $this->option('limit');
        if ($limit < 1 || $limit > 500) {
            $this->error('Limit must be between 1 and 500.');

            return self::INVALID;
        }

        $shipments = DB::table('shipments as parcel')
            ->leftJoin('orders as parent', function ($join): void {
                $join->on('parent.id', '=', 'parcel.order_id')->on('parent.tenant_id', '=', 'parcel.tenant_id');
            })
            ->whereNull('parent.id')->orderBy('parcel.id')->limit($limit)
            ->get(['parcel.id', 'parcel.tenant_id', 'parcel.order_id']);
        $quotes = DB::table('provider_rate_quotes as quote')
            ->leftJoin('shipments as parcel', function ($join): void {
                $join->on('parcel.id', '=', 'quote.shipment_id')->on('parcel.tenant_id', '=', 'quote.tenant_id');
            })
            ->whereNotNull('quote.shipment_id')->whereNull('parcel.id')->orderBy('quote.id')->limit($limit)
            ->get(['quote.id', 'quote.tenant_id', 'quote.shipment_id']);
        $outbound = DB::table('shipments')->whereNull('voided_at')->whereNotNull('tracking_number')
            ->where('tracking_number', '!=', '')->groupBy('tenant_id', 'order_id', 'carrier', 'tracking_number')
            ->havingRaw('COUNT(*) > 1')->orderByRaw('MIN(id)')->limit($limit)
            ->get(['tenant_id', 'order_id', DB::raw('MIN(id) AS first_id'), DB::raw('COUNT(*) AS copies')]);
        $reverse = DB::table('return_shipments as parcel')
            ->join('return_requests as parent', 'parent.id', '=', 'parcel.return_request_id')
            ->whereNotNull('parcel.tracking_number')->where('parcel.tracking_number', '!=', '')
            ->groupBy('parent.tenant_id', 'parcel.return_request_id', 'parcel.carrier', 'parcel.tracking_number')
            ->havingRaw('COUNT(*) > 1')->orderByRaw('MIN(parcel.id)')->limit($limit)
            ->get(['parent.tenant_id', 'parcel.return_request_id', DB::raw('MIN(parcel.id) AS first_id'), DB::raw('COUNT(*) AS copies')]);

        $this->line('Shipments without a matching tenant order');
        $this->table(['Shipment', 'Tenant', 'Order'], $shipments->map(fn ($row) => (array) $row)->all());
        $this->line('Quotes with invalid shipment ownership');
        $this->table(['Quote', 'Tenant', 'Shipment'], $quotes->map(fn ($row) => (array) $row)->all());
        $this->line('Outbound groups with repeated tracking references');
        $this->table(['Tenant', 'Order', 'First shipment', 'Count'], $outbound->map(fn ($row) => (array) $row)->all());
        $this->line('Return groups with repeated tracking references');
        $this->table(['Tenant', 'Return', 'First shipment', 'Count'], $reverse->map(fn ($row) => (array) $row)->all());
        $this->line('Repeated tracking references require review. A shared carrier reference can cover multiple physical boxes.');

        return $shipments->isNotEmpty() || $quotes->isNotEmpty() ? self::FAILURE : self::SUCCESS;
    }
}
