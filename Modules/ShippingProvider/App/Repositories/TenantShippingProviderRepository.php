<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;

class TenantShippingProviderRepository extends CustomBaseRepository
{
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
