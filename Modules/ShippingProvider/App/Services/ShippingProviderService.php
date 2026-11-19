<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;
use Modules\ShippingProvider\App\Contracts\ShippingProviderServiceInterface;
use Modules\ShippingProvider\App\Models\ShipmentLabel;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;
use Modules\ShippingProvider\App\Repositories\ShippingProviderRepository;
use Modules\ShippingProvider\App\Repositories\TenantShippingProviderRepository;

class ShippingProviderService extends BaseService implements ShippingProviderServiceInterface
{
    public function __construct(
        private readonly ShippingProviderRepository $providerRepository,
        private readonly TenantShippingProviderRepository $tenantProviderRepository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->providerRepository;
    }

    public function updateOne(array $data, int $id): bool
    {
        if (! array_key_exists('code', $data)) {
            return parent::updateOne($data, $id);
        }

        return DB::transaction(function () use ($data, $id): bool {
            $provider = $this->providerRepository->lockProvider($id);
            if ($data['code'] !== $provider->code) {
                $this->tenantProviderRepository->lockProviderBindings($id);
                if ($this->hasRetainedBostaEvidence($id)) {
                    throw ValidationException::withMessages([
                        'code' => __('shippingprovider::app.provider-code-has-bosta-evidence'),
                    ]);
                }
            }

            return parent::updateOne($data, $id);
        }, 3);
    }

    public function deleteOne(int $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $this->providerRepository->lockProvider($id);
            $this->tenantProviderRepository->lockProviderBindings($id);
            if ($this->providerRepository->hasWebhookEvidence($id)) {
                throw ValidationException::withMessages([
                    'provider' => __('shippingprovider::app.provider-has-evidence'),
                ]);
            }
            if ($this->hasRetainedBostaEvidence($id)) {
                throw ValidationException::withMessages([
                    'provider' => __('shippingprovider::app.provider-has-bosta-evidence'),
                ]);
            }

            return parent::deleteOne($id);
        }, 3);
    }

    private function hasRetainedBostaEvidence(int $providerId): bool
    {
        return $this->providerRepository->hasBostaBookingEvidence($providerId)
            || $this->tenantProviderRepository->hasBostaEvidenceForProvider($providerId);
    }

    public function availableForTenant(int $tenantId, string $search, int $perPage): LengthAwarePaginator
    {
        return $this->providerRepository->availableForTenant($tenantId, $search, $perPage);
    }

    /**
     * Detail-screen aggregates that BaseService::findOneById() has no
     * plumbing for (it supports `with`/`withCount` only).
     *
     * `shipments` has NO provider_id — only a free-text `carrier` column —
     * so the ONLY provider→shipment path is
     * shipment_labels.provider_id → shipment_labels.shipment_id → shipments.id.
     * The breakdown therefore counts *labelled* shipments, and the UI copy
     * says so. It is zero-filled across every ShipmentStatus case so the
     * frontend can render a stable row set.
     */
    public function attachShowAggregates(ShippingProvider $provider): ShippingProvider
    {
        $provider->loadMax('labels as last_label_at', 'created_at');
        $provider->loadMax('rateQuotes as last_rate_quote_at', 'created_at');

        $breakdown = array_fill_keys(ShipmentStatus::values(), 0);

        $tally = Shipment::query()
            ->whereIn(
                'id',
                ShipmentLabel::query()
                    ->where('provider_id', $provider->id)
                    ->select('shipment_id'),
            )
            ->groupBy('status')
            ->selectRaw('status, COUNT(*) as aggregate')
            ->pluck('aggregate', 'status');

        foreach ($tally as $status => $count) {
            $key = $status instanceof ShipmentStatus ? $status->value : (int) $status;

            // Defensive: a row carrying a status outside the enum would
            // otherwise vanish from the total.
            $breakdown[$key] = ($breakdown[$key] ?? 0) + (int) $count;
        }

        $provider->setAttribute('shipment_status_breakdown', $breakdown);
        $provider->setAttribute('shipments_count', array_sum($breakdown));

        return $provider;
    }

    public function listTenantProviders(int $tenantId, array $filters = []): LengthAwarePaginator
    {
        $filters = array_merge($filters, ['tenantId' => $tenantId]);

        return $this->tenantProviderRepository->getAll(
            filters: $filters,
            with: ['provider'],
        )->paginate(15);
    }

    public function enableForTenant(int $tenantId, int $providerId, bool $isActive = true): TenantShippingProvider
    {
        $provider = ShippingProvider::findOrFail($providerId);

        $existing = TenantShippingProvider::query()
            ->where('tenant_id', $tenantId)
            ->where('provider_id', $providerId)
            ->first();

        if ($existing) {
            throw new \Exception(__('shippingprovider::app.tenant.shipping_providers.already-enabled'));
        }

        return DB::transaction(function () use ($tenantId, $providerId, $isActive) {
            return TenantShippingProvider::create([
                'tenant_id' => $tenantId,
                'provider_id' => $providerId,
                'is_active' => (int) $isActive,
            ]);
        });
    }

    public function updateCredentials(int $tenantId, int $providerId, array $credentials): bool
    {
        $binding = $this->resolveTenantBinding($tenantId, $providerId);

        return DB::transaction(function () use ($binding, $credentials) {
            return $binding->update(['credentials' => $credentials]);
        });
    }

    public function updateVendorLabelPolicy(int $tenantId, int $providerId, bool $enabled): void
    {
        DB::transaction(function () use ($tenantId, $providerId, $enabled): void {
            $binding = $this->resolveTenantBinding($tenantId, $providerId, true);
            $old = (int) $binding->vendor_label_purchase_enabled;
            if ($old === (int) $enabled) {
                return;
            }
            $binding->update(['vendor_label_purchase_enabled' => (int) $enabled]);
            $actor = Auth::guard('tenant-api')->user();
            DB::afterCommit(fn () => app(AuditLogServiceInterface::class)->record(
                'shipping.vendor-label-policy', $binding,
                ['old' => $old, 'new' => (int) $enabled, 'provider_id' => $providerId], $actor,
            ));
        });
    }

    public function toggleActive(int $tenantId, int $providerId, bool $active): bool
    {
        $binding = $this->resolveTenantBinding($tenantId, $providerId);

        return DB::transaction(function () use ($binding, $active) {
            return $binding->update(['is_active' => $active]);
        });
    }

    public function detachFromTenant(int $tenantId, int $providerId): bool
    {
        return DB::transaction(function () use ($tenantId, $providerId): bool {
            $this->tenantProviderRepository->lockTenant($tenantId);
            $binding = $this->resolveTenantBinding($tenantId, $providerId, lock: true);
            if ($this->tenantProviderRepository->hasBostaEvidenceForBinding($binding)) {
                throw ValidationException::withMessages([
                    'provider' => __('shippingprovider::app.account-has-bosta-evidence'),
                ]);
            }

            return (bool) $binding->delete();
        }, 3);
    }

    /**
     * Resolve a tenant-provider binding or raise a "not found" — used by
     * every cross-tenant-touching method so a missing/wrong-tenant row maps
     * uniformly to a 404 in the controller layer (Principle I).
     *
     * @throws \Exception when the binding does not exist.
     */
    protected function resolveTenantBinding(int $tenantId, int $providerId, bool $lock = false): TenantShippingProvider
    {
        $binding = TenantShippingProvider::query()
            ->where('tenant_id', $tenantId)
            ->where('provider_id', $providerId)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first();

        if (! $binding) {
            throw new ModelNotFoundException(__('shippingprovider::app.tenant.shipping_providers.not-enabled'));
        }

        return $binding;
    }
}
