<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories;

use Modules\GiftCard\App\Contracts\GiftCardStaffApprovalRepositoryInterface;
use Modules\GiftCard\App\Models\GiftCardStaffApproval;
use Modules\GiftCard\App\Repositories\Concerns\TenantScopedRepository;

final class GiftCardStaffApprovalRepository extends TenantScopedRepository implements GiftCardStaffApprovalRepositoryInterface
{
    public function model(): string
    {
        return GiftCardStaffApproval::class;
    }

    public function createApproval(int $tenantId, array $attributes): GiftCardStaffApproval
    {
        return $this->model->newQuery()->create(['tenant_id' => $tenantId] + $attributes);
    }
}
