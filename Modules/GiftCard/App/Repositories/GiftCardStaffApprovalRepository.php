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
        $record = new GiftCardStaffApproval(['tenant_id' => $tenantId] + $attributes);
        $this->persist($record);

        return $record;
    }

    public function updateApproval(GiftCardStaffApproval $approval, array $values): void
    {
        $this->persist($approval->fill($values));
    }

    public function loadCard(GiftCardStaffApproval $approval): GiftCardStaffApproval
    {
        return $approval->load(['giftCard' => fn ($query) => $query
            ->where('tenant_id', $approval->tenant_id)->select(['id', 'public_id'])]);
    }
}
