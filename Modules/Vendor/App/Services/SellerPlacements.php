<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Product\App\Models\Product;
use Modules\Vendor\App\Models\TenantVendor;

final class SellerPlacements
{
    public function list(int $tenantId, int $linkId): array
    {
        $link = $this->link($tenantId, $linkId);

        $page = DB::table('seller_placements')->where('tenant_id', $tenantId)->where('vendor_id', $link->vendor_id)
            ->orderByDesc('id')->paginate(20, ['id', 'product_id', 'amount', 'currency_id', 'starts_at', 'ends_at', 'verified_at', 'cancelled_at']);

        return ['records' => $page->items(), 'last_page' => $page->lastPage()];
    }

    public function create(int $tenantId, int $linkId, int $actorId, array $data): int
    {
        $start = CarbonImmutable::parse($data['starts_at'])->utc();
        $end = CarbonImmutable::parse($data['ends_at'])->utc();
        if ($end->gt($start->addDays(30))) {
            throw ValidationException::withMessages(['ends_at' => __('vendor::placement.duration')]);
        }

        return DB::transaction(function () use ($tenantId, $linkId, $actorId, $data, $start, $end): int {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
            $link = $this->link($tenantId, $linkId);
            if (DB::table('seller_placements')->where('tenant_id', $tenantId)->whereNull('cancelled_at')
                ->where('starts_at', '<', $end->toDateTimeString())->where('ends_at', '>', $start->toDateTimeString())->exists()) {
                throw ValidationException::withMessages(['starts_at' => __('vendor::placement.conflict')]);
            }
            $product = Product::query()->where('tenant_id', $tenantId)->where('vendor_id', $link->vendor_id)
                ->published()->findOrFail($data['product_id']);
            $currency = DB::table('tenant_settings')->where('tenant_id', $tenantId)->value('currency_id');
            if (! $currency) {
                throw ValidationException::withMessages(['amount' => __('vendor::placement.currency')]);
            }

            return DB::table('seller_placements')->insertGetId([
                'tenant_id' => $tenantId, 'vendor_id' => $link->vendor_id, 'product_id' => $product->id,
                'currency_id' => $currency, 'amount' => $data['amount'], 'created_by' => $actorId,
                'starts_at' => $start->toDateTimeString(), 'ends_at' => $end->toDateTimeString(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);
    }

    public function verify(int $tenantId, int $linkId, int $id, int $actorId, string $reference): void
    {
        DB::transaction(function () use ($tenantId, $linkId, $id, $actorId, $reference): void {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
            $link = $this->link($tenantId, $linkId);
            $query = DB::table('seller_placements')->where('tenant_id', $tenantId)->where('vendor_id', $link->vendor_id)->where('id', $id);
            $row = $query->lockForUpdate()->firstOrFail();
            if ($row->verified_at !== null || $row->cancelled_at !== null || (int) $row->created_by === $actorId
                || CarbonImmutable::parse($row->ends_at, 'UTC')->isPast()) {
                throw ValidationException::withMessages(['payment_reference' => __('vendor::placement.review')]);
            }
            $reference = strtoupper(trim($reference));
            $placements = DB::table('seller_placements')->where('tenant_id', $tenantId);
            if ((clone $placements)->where('payment_reference', $reference)->exists()
                || $placements->whereNotNull('verified_at')->whereNull('cancelled_at')
                    ->where('starts_at', '<', $row->ends_at)->where('ends_at', '>', $row->starts_at)->exists()) {
                throw ValidationException::withMessages(['payment_reference' => __('vendor::placement.conflict')]);
            }
            $query->update(['verified_by' => $actorId, 'verified_at' => now(), 'payment_reference' => $reference, 'updated_at' => now()]);
        }, 3);
    }

    public function cancel(int $tenantId, int $linkId, int $id): void
    {
        DB::transaction(function () use ($tenantId, $linkId, $id): void {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
            $link = $this->link($tenantId, $linkId);
            $query = DB::table('seller_placements')->where('tenant_id', $tenantId)->where('vendor_id', $link->vendor_id)->where('id', $id);
            $query->firstOrFail();
            $query->whereNull('cancelled_at')->update(['cancelled_at' => now(),
                'cancelled_by' => auth('tenant-api')->id(), 'updated_at' => now()]);
        }, 3);
    }

    public function visible(int $tenantId): Collection
    {
        $now = now('UTC')->toDateTimeString();

        return Product::query()->where('products.tenant_id', $tenantId)->published()
            ->whereHas('variants', fn ($variants) => $variants->matchingShopOptions(['inStock' => true]))
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('seller_placements as placement')
                ->whereColumn('placement.tenant_id', 'products.tenant_id')->whereColumn('placement.vendor_id', 'products.vendor_id')
                ->whereColumn('placement.product_id', 'products.id')->whereNotNull('placement.verified_at')
                ->whereNull('placement.cancelled_at')->where('placement.starts_at', '<=', $now)->where('placement.ends_at', '>', $now))
            ->with('translations')->limit(1)->get();
    }

    private function link(int $tenantId, int $linkId): TenantVendor
    {
        return TenantVendor::query()->where('tenant_id', $tenantId)->findOrFail($linkId);
    }
}
