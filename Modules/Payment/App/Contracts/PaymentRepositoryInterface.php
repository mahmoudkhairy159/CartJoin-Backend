<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Models\Payment;

interface PaymentRepositoryInterface extends CrudRepositoryInterface
{
    public function checkoutPayments(int $tenantId, array $invoiceIds, array $columns = ['*']): array;

    public function latestForFulfillment(Order $order, bool $lock = true): ?Payment;

    public function expectedFulfillmentAmount(Order $order, Payment $payment): string;

    public function invoiceHasPhysicalRelease(int $tenantId, int $invoiceId): bool;

    public function invoiceIdsWithPhysicalRelease(int $tenantId, array $invoiceIds): array;

    public function list(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findById(int $id, int $tenantId): Payment;

    public function findByIdGlobal(int $id): Payment;

    public function findByIdGlobalForUpdate(int $id): Payment;

    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function create(array $data): Payment;

    public function update(array $data, int $id): Payment;

    public function findByIdForUser(int $id, int $userId, bool $forUpdate = false): Payment;

    public function listForUser(int $tenantId, int $userId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function lockTenant(int $tenantId): void;

    public function saveChanges(Payment $record, array $changes): void;
}
