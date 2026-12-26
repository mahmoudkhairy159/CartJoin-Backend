<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Requests\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use Modules\Reports\App\Http\Requests\ReportPeriodRequest;
use Modules\Vendor\App\Contracts\VendorWorkspaceReadInterface;

final class ReportRequest extends ReportPeriodRequest
{
    public function authorize(): bool
    {
        [$tenant, $vendor] = $this->workspace();
        abort_unless($tenant > 0 && $vendor > 0 && app(VendorWorkspaceReadInterface::class)->isApproved($tenant, $vendor), 404);

        return true;
    }

    /** @return array{int,int} */
    public function workspace(): array
    {
        return [(int) app(TenantContextInterface::class)->id(), (int) $this->user('vendor-api')?->vendor_id];
    }
}
