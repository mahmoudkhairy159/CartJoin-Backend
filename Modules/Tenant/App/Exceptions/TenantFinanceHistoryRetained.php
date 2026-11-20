<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

final class TenantFinanceHistoryRetained extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'statusCode' => 409,
            'message' => __('tenant::app.admin.tenants.finance-history-retained'),
            'errors' => ['tenant-finance-history-retained' => [__('tenant::app.admin.tenants.finance-history-retained')]],
        ], 409);
    }
}
