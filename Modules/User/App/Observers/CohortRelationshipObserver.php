<?php

declare(strict_types=1);

namespace Modules\User\App\Observers;

use Modules\User\App\Events\TenantCustomerEligibilityChanged;
use Modules\User\App\Models\TenantCustomer;
use Modules\User\App\Repositories\CohortAcquisitionRepository;

final readonly class CohortRelationshipObserver
{
    public function __construct(private CohortAcquisitionRepository $repository) {}

    public function created(TenantCustomer $relationship): void
    {
        $this->repository->relationship((int) $relationship->tenant_id, (int) $relationship->user_id);
        TenantCustomerEligibilityChanged::dispatch((int) $relationship->tenant_id);
    }

    public function updated(TenantCustomer $relationship): void
    {
        if ($relationship->wasChanged(['is_active', 'blocked'])) {
            TenantCustomerEligibilityChanged::dispatch((int) $relationship->tenant_id);
        }
    }

    public function deleted(TenantCustomer $relationship): void
    {
        TenantCustomerEligibilityChanged::dispatch((int) $relationship->tenant_id);
    }
}
