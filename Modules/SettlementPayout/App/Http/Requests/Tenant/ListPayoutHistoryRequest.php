<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use Modules\SettlementPayout\App\Http\Requests\PayoutHistoryRequest;

final class ListPayoutHistoryRequest extends PayoutHistoryRequest
{
    public function authorize(): bool
    {
        return $this->user('tenant-api') !== null;
    }

    protected function tenantScope(): int
    {
        $tenantId = $this->container->make(TenantContextInterface::class)->id();
        abort_if($tenantId === null, 404);

        return $tenantId;
    }
}
