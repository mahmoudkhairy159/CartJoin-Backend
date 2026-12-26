<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

use Modules\User\App\Models\TenantCustomer;
use Modules\User\App\Models\User;

interface TenantCustomerRepositoryInterface
{
    public function ensureRelationship(int $tenantId, int $userId): TenantCustomer;

    public function requireRelationship(?int $tenantId, int $userId, bool $lock = false): TenantCustomer;

    public function updateAccess(TenantCustomer $relationship, array $changes): void;

    public function alignRegistrationDates(TenantCustomer $relationship, User $customer): void;
}
