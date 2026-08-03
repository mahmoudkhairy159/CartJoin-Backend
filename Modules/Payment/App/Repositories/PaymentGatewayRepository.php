<?php

declare(strict_types=1);

namespace Modules\Payment\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Payment\App\Contracts\PaymentGatewayRepositoryInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Models\PaymentGateway;

class PaymentGatewayRepository extends CustomBaseRepository implements PaymentGatewayRepositoryInterface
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
        return $this->getAll(filters: $filters, perPage: $perPage)
            ->where('tenant_id', $tenantId)
            ->orderBy('sort_order')
            ->paginate($perPage);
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

    public function update(array $data, int $id): PaymentGateway
    {
        return parent::updateOne($data, $id);
    }

    public function delete(int $id): bool
    {
        return parent::deleteOne($id);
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
            ->where('provider', $provider)
            ->where('is_active', true)
            ->first();
    }
}
