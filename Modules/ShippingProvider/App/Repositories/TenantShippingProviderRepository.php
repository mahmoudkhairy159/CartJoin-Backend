<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\ShippingProvider\App\Contracts\TenantShippingProviderRepositoryInterface;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;

class TenantShippingProviderRepository extends CustomBaseRepository implements TenantShippingProviderRepositoryInterface
{
    public function listForTenant(int $tenantId, array $filters): LengthAwarePaginator
    {
        return $this->getAll(
            filters: [...$filters, 'tenantId' => $tenantId],
            with: ['provider'],
        )->where('tenant_id', $tenantId)->paginate(15);
    }

    public function findBinding(int $tenantId, int $providerId, bool $lock = false): ?TenantShippingProvider
    {
        return TenantShippingProvider::query()
            ->where('tenant_id', $tenantId)
            ->where('provider_id', $providerId)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first();
    }

    public function createBinding(int $tenantId, ShippingProvider $provider, bool $isActive): TenantShippingProvider
    {
        $binding = new TenantShippingProvider([
            'tenant_id' => $tenantId,
            'provider_id' => $provider->id,
            'is_active' => (int) $isActive,
        ]);
        if (! $binding->save()) {
            throw new \RuntimeException(__('basemodule::app.create-failed'));
        }

        return $binding->setRelation('provider', $provider);
    }

    public function updateBinding(TenantShippingProvider $binding, array $attributes): bool
    {
        $changes = array_intersect_key($attributes, array_flip(['credentials', 'is_active', 'vendor_label_purchase_enabled']));
        if (! $binding->update($changes)) {
            throw new \RuntimeException(__('basemodule::app.update-failed'));
        }

        return true;
    }

    public function deleteBinding(TenantShippingProvider $binding): bool
    {
        if (! $binding->delete()) {
            throw new \RuntimeException(__('basemodule::app.delete-failed'));
        }

        return true;
    }

    public function lockTenant(int $tenantId): void
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
    }

    public function lockProviderBindings(int $providerId): void
    {
        DB::table('tenant_shipping_providers')->where('provider_id', $providerId)
            ->orderBy('id')->lockForUpdate()->get(['id']);
    }

    public function hasBostaEvidenceForBinding(TenantShippingProvider $binding): bool
    {
        return $this->accountsWithBostaEvidence((int) $binding->provider_id)
            ->where('account.tenant_id', $binding->tenant_id)->where('account.id', $binding->id)->exists();
    }

    public function hasBostaEvidenceForProvider(int $providerId): bool
    {
        return $this->accountsWithBostaEvidence($providerId)->exists();
    }

    private function accountsWithBostaEvidence(int $providerId): Builder
    {
        return DB::table('tenant_shipping_providers as account')->where('account.provider_id', $providerId)
            ->where(function (Builder $evidence): void {
                foreach (['bosta_bookings', 'bosta_return_pickups', 'bosta_remittance_lines', 'bosta_statement_batches'] as $table) {
                    $evidence->orWhereExists(function (Builder $source) use ($table): void {
                        $source->from($table.' as source')->selectRaw('1')
                            ->whereColumn('source.tenant_id', 'account.tenant_id')->whereColumn('source.binding_id', 'account.id');
                    });
                }
            });
    }

    public function model(): string
    {
        return TenantShippingProvider::class;
    }

    protected function fileFields(): array
    {
        return [];
    }
}
