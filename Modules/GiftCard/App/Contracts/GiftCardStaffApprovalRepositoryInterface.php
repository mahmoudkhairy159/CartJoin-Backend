<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\GiftCard\App\Models\GiftCardStaffApproval;

interface GiftCardStaffApprovalRepositoryInterface
{
    public function queryForTenant(int $tenantId): Builder;

    public function createApproval(int $tenantId, array $attributes): GiftCardStaffApproval;

    public function updateApproval(GiftCardStaffApproval $approval, array $values): void;

    public function loadCard(GiftCardStaffApproval $approval): GiftCardStaffApproval;
}
