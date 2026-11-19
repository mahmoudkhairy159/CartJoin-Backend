<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Contracts\MerchantLifecycleCommerceRepositoryInterface;
use Modules\Order\App\Models\OrderOperationsPlacement;

final class MerchantLifecycleCommerceRepository extends CustomBaseRepository implements MerchantLifecycleCommerceRepositoryInterface
{
    public function model(): string
    {
        return OrderOperationsPlacement::class;
    }

    public function rolloutAt(string $source): ?string
    {
        $table = match ($source) {
            'placement' => 'order_operations_rollout','physical' => 'merchant_commerce_rollout',default => throw new \InvalidArgumentException('Unsupported retained source.')
        };

        return Schema::hasTable($table) ? DB::table($table)->where('id', 1)->value('recorded_at') : null;
    }

    public function placements(int $tenantId, ?int $vendorId, CarbonImmutable $asOf, int $after): array
    {
        if (! Schema::hasTable('order_operations_placements')) {
            return [];
        }

        return DB::table('order_operations_placements')->where('tenant_id', $tenantId)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('orders as replacement')
                ->whereColumn('replacement.id', 'order_operations_placements.order_id')
                ->whereColumn('replacement.tenant_id', 'order_operations_placements.tenant_id')
                ->whereNotNull('replacement.replacement_for_return_id'))
            ->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId))
            ->where('order_id', '>', $after)->where('recorded_at', '<', $this->stamp($asOf))
            ->orderBy('order_id')->limit(200)->get()->all();
    }

    public function bindings(int $tenantId, array $ids, CarbonImmutable $asOf): array
    {
        if (! Schema::hasTable('order_operations_invoice_bindings')) {
            return [];
        }

        return DB::table('order_operations_invoice_bindings')->where('tenant_id', $tenantId)->whereIn('order_id', $ids)->where('recorded_at', '<', $this->stamp($asOf))->get()->keyBy('order_id')->all();
    }

    public function receipts(int $tenantId, array $ids, CarbonImmutable $asOf): array
    {
        if (! Schema::hasTable('order_fulfillment_receipts') || ! Schema::hasColumn('order_fulfillment_receipts', 'precise_recorded_at')) {
            return [];
        }

        // New producer time is authoritative. An old rounded second cannot leak a receipt across the cutoff.
        return DB::table('order_fulfillment_receipts')->where('tenant_id', $tenantId)->whereIn('order_id', $ids)->where(function ($q) use ($asOf): void {
            $q->where('precise_recorded_at', '<', $this->stamp($asOf))->orWhere(fn ($old) => $old->whereNull('precise_recorded_at')->where('recorded_at', '<', $asOf->startOfSecond()->format('Y-m-d H:i:s')));
        })->orderBy('id')->get()->groupBy('order_id')->map(fn ($rows) => $rows->all())->all();
    }

    private function stamp(CarbonImmutable $time): string
    {
        return $time->utc()->format('Y-m-d H:i:s.u');
    }
}
