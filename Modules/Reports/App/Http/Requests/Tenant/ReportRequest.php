<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Requests\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use Modules\Reports\App\Http\Requests\ReportPeriodRequest;

final class ReportRequest extends ReportPeriodRequest
{
    public function authorize(): bool
    {
        return $this->user('tenant-api') !== null && $this->tenantId() > 0;
    }

    public function tenantId(): int
    {
        return (int) app(TenantContextInterface::class)->id();
    }
}
