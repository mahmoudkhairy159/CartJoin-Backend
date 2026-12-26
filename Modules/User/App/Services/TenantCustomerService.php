<?php

declare(strict_types=1);

namespace Modules\User\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantNotResolvable;
use Modules\User\App\Contracts\TenantCustomerRepositoryInterface;
use Modules\User\App\Contracts\TenantCustomerServiceInterface;
use Modules\User\App\Models\TenantCustomer;
use Modules\User\App\Models\User;

final readonly class TenantCustomerService implements TenantCustomerServiceInterface
{
    public function __construct(
        private TenantContextInterface $context,
        private TenantCustomerRepositoryInterface $repository,
    ) {}

    public function ensureRelationship(User $customer): TenantCustomer
    {
        $tenantId = $this->context->id();
        if ($tenantId === null || ! $customer->exists || $customer->is_guest
            || ! $customer->is_active || $customer->blocked || $customer->deleted_by_user_at !== null) {
            throw new TenantNotResolvable;
        }

        $relationship = $this->repository->ensureRelationship($tenantId, (int) $customer->getKey());
        if ($relationship->is_active !== 1 || $relationship->blocked !== 0) {
            throw new TenantNotResolvable;
        }

        return $relationship;
    }
}
