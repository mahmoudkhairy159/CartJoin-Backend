<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\ShippingProvider\App\Models\ShippingProvider;

class ShippingProviderRepository extends CustomBaseRepository
{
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
