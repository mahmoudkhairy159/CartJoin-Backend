<?php

declare(strict_types=1);

namespace Modules\Payment\App\Repositories;

use App\Support\ApiPagination;
use Modules\Payment\App\Enums\PaymentGatewayProviderCode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Models\PaymentGateway;

class PaymentGatewayRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return PaymentGateway::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function list(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->getAll(filters: $filters)
            ->where('tenant_id', $tenantId)
            ->orderBy('sort_order')
            ->paginate(ApiPagination::limit($perPage));
    }

    public function findById(int $id, int $tenantId): PaymentGateway
    {
        /** @var PaymentGateway $gateway */
        $gateway = PaymentGateway::where('id', $id)
            ->where('tenant_id', $tenantId)
            ->firstOrFail();

        return $gateway;
    }

    public function create(array $data): PaymentGateway
    {
        return parent::createOne($data);
    }

    /**
     * $id is intentionally untyped — BaseRepository::update(array $attributes, $id)
     * declares it without a type, and PHP's LSP override rules forbid a child
     * class from adding a parameter type a concrete parent left untyped
     * (unlike interfaces, this is a hard fatal error, not a lint warning).
     */
    public function update(array $data, $id): PaymentGateway
    {
        return parent::updateOne($data, (int) $id);
    }

    /**
     * $id is untyped for the same reason as update() above —
     * BaseRepository::delete($id) leaves it untyped.
     */
    public function delete($id): bool
    {
        return parent::deleteOne((int) $id);
    }

    public function getActive(int $tenantId): Collection
    {
        return PaymentGateway::where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();
    }

    public function findActiveByProvider(int $tenantId, PaymentGatewayProvider $provider): ?PaymentGateway
    {
        return PaymentGateway::where('tenant_id', $tenantId)
            ->where('provider', PaymentGatewayProviderCode::tryFromWire($provider->value)?->value ?? 0)
            ->where('is_active', true)
            ->first();
    }

    /**
     * Find a tenant's gateway row for a provider regardless of `is_active`.
     *
     * `is_active` only controls whether a provider is offered for NEW
     * checkout selection. Verifying a webhook or dispatching a refund for an
     * already-existing payment must keep working after the tenant disables
     * (but has not deleted) the gateway — otherwise a routine deactivation
     * strands in-flight captures/refunds (BUG-008).
     */
    public function findByProvider(int $tenantId, PaymentGatewayProvider $provider): ?PaymentGateway
    {
        return PaymentGateway::where('tenant_id', $tenantId)
            ->where('provider', PaymentGatewayProviderCode::tryFromWire($provider->value)?->value ?? 0)
            ->first();
    }
}
