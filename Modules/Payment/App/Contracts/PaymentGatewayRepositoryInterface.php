<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Models\PaymentGateway;

interface PaymentGatewayRepositoryInterface extends CrudRepositoryInterface
{
    public function list(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findById(int $id, int $tenantId, bool $lock = false): PaymentGateway;

    public function create(array $data): PaymentGateway;

    public function updateLockedGateway(PaymentGateway $gateway, array $data): PaymentGateway;

    public function deleteLockedGateway(PaymentGateway $gateway): void;

    public function getActive(int $tenantId): Collection;

    public function findActiveByProvider(int $tenantId, PaymentGatewayProvider $provider): ?PaymentGateway;

    public function findByProvider(int $tenantId, PaymentGatewayProvider $provider): ?PaymentGateway;
}
