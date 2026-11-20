<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories;

use Modules\GiftCard\App\Models\GiftCardStaffApproval;
use Modules\GiftCard\App\Repositories\Concerns\TenantScopedRepository;

final class GiftCardStaffApprovalRepository extends TenantScopedRepository
{
    public function model(): string
    {
        return GiftCardStaffApproval::class;
    }
}
