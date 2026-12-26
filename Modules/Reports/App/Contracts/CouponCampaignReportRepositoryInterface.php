<?php

declare(strict_types=1);

namespace Modules\Reports\App\Contracts;

use Illuminate\Support\Collection;

interface CouponCampaignReportRepositoryInterface
{
    public function campaignRows(?int $tenantId, ?int $vendorId, string $from, string $to, bool $byVendor): Collection;
}
