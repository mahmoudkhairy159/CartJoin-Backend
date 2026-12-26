<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Shipping\App\Models\Shipment;
use Modules\ShippingProvider\App\Contracts\ShippingProviderRepositoryInterface;
use Modules\ShippingProvider\App\Models\ShipmentLabel;
use Modules\ShippingProvider\App\Models\ShippingProvider;

class ShippingProviderRepository extends CustomBaseRepository implements ShippingProviderRepositoryInterface
{
    public function findProvider(int $providerId): ShippingProvider
    {
        return ShippingProvider::findOrFail($providerId);
    }

    public function adminDetail(int $id): ShippingProvider
    {
        // Use the ID to break same-second ties in each ten-row activity preview.
        $relations = [
            'tenantBindings' => fn ($query) => $query->with('tenant.translations')->orderBy('id'),
            'labels' => fn ($query) => $query->with(['tenant.translations', 'shipment.order'])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(10),
            'rateQuotes' => fn ($query) => $query->with(['tenant.translations', 'currency', 'shipment.order'])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(10),
        ];
        // The admin guard does not automatically filter inactive bindings.
        $counts = [
            'tenantBindings',
            'tenantBindings as active_tenant_bindings_count' => fn ($query) => $query->where('is_active', 1),
            'tenantBindings as credentialed_tenant_bindings_count' => fn ($query) => $query->whereNotNull('credentials'),
            'tenantBindings as vendor_label_purchase_tenants_count' => fn ($query) => $query->where('vendor_label_purchase_enabled', 1),
            'labels',
            'rateQuotes',
            'rateQuotes as active_rate_quotes_count' => fn ($query) => $query->unexpired(),
        ];

        return $this->getOneById($id, with: $relations, withCount: $counts)
            ?? throw (new ModelNotFoundException)->setModel(ShippingProvider::class, [$id]);
    }

    public function loadActivityDates(ShippingProvider $provider): void
    {
        $provider->loadMax('labels as last_label_at', 'created_at');
        $provider->loadMax('rateQuotes as last_rate_quote_at', 'created_at');
    }

    public function labelledShipmentCounts(int $providerId): Collection
    {
        return Shipment::query()
            ->whereIn(
                'id',
                ShipmentLabel::query()
                    ->where('provider_id', $providerId)
                    ->select('shipment_id'),
            )
            ->groupBy('status')
            ->selectRaw('status, COUNT(*) as aggregate')
            ->pluck('aggregate', 'status');
    }

    public function availableForTenant(int $tenantId, string $search, int $perPage): LengthAwarePaginator
    {
        return ShippingProvider::query()
            ->select(['id', 'name'])
            ->where('status', 1)
            ->whereDoesntHave('tenantBindings', fn (Builder $query) => $query->where('tenant_id', $tenantId))
            ->filter(['search' => $search])
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(ApiPagination::limit($perPage));
    }

    public function hasWebhookEvidence(int $id): bool
    {
        return DB::table('shipping_webhook_receipts')->where('provider_id', $id)->exists();
    }

    public function lockProvider(int $id): ShippingProvider
    {
        return ShippingProvider::query()->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    public function hasBostaBookingEvidence(int $id): bool
    {
        return DB::table('bosta_bookings')->where('provider_id', $id)->exists();
    }

    public function model(): string
    {
        return ShippingProvider::class;
    }

    protected function fileFields(): array
    {
        return [];
    }
}
