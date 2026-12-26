<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\OrderReturn\App\Contracts\ReturnDetailReadInterface;
use Modules\OrderReturn\App\Contracts\ReturnDetailRepositoryInterface;
use Modules\OrderReturn\App\Models\ReturnRequest;

final readonly class ReturnDetailReadService implements ReturnDetailReadInterface
{
    public function __construct(
        private ReturnDetailRepositoryInterface $details,
        private TenantContextInterface $tenant,
    ) {}

    public function tenantAction(ReturnRequest $return): ReturnRequest
    {
        return $this->details->loadTenantDetails($this->scoped($return));
    }

    public function tenantIntake(ReturnRequest $return): ReturnRequest
    {
        return $this->details->loadTenantDetails($this->scoped($return), withReceipts: true);
    }

    public function tenantExchange(ReturnRequest $return): ReturnRequest
    {
        return $this->details->loadTenantDetails($this->scoped($return), withExchange: true);
    }

    public function customerDetail(ReturnRequest $return, int $userId): ReturnRequest
    {
        return $this->details->loadCustomerDetails($this->scoped($return, $userId), withOrderItem: true);
    }

    public function customerCreation(ReturnRequest $return, int $userId): ReturnRequest
    {
        return $this->details->loadCustomerDetails($this->scoped($return, $userId), withOrderItem: false);
    }

    // A mutation may return a freshly read model. Verify its owner before loading any child rows.
    private function scoped(ReturnRequest $return, ?int $userId = null): ReturnRequest
    {
        if ($this->tenant->id() !== (int) $return->tenant_id
            || ($userId !== null && $userId !== (int) $return->user_id)) {
            throw (new ModelNotFoundException)->setModel(ReturnRequest::class, [$return->id]);
        }

        return $return;
    }
}
