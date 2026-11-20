<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Models\GiftCardStaffApproval;
use Modules\TenantAdmin\App\Models\TenantAdmin;

interface GiftCardStaffServiceInterface
{
    public function issue(int $tenantId, array $data, TenantAdmin $actor): GiftCard|GiftCardStaffApproval;

    public function adjust(int $tenantId, string $publicId, array $data, TenantAdmin $actor): GiftCard|GiftCardStaffApproval;

    public function cancel(int $tenantId, string $publicId, string $reason, TenantAdmin $actor): GiftCard|GiftCardStaffApproval;

    public function approvals(int $tenantId, int $actorId, bool $reviewer, int $perPage = 15): LengthAwarePaginator;

    public function review(int $tenantId, string $publicId, bool $approved, string $reason, TenantAdmin $reviewer): GiftCardStaffApproval;
}
