<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use Illuminate\Support\Facades\Log;

final class IsolationViolationReporter
{
    public function recordSyntheticResult(
        string $probe,
        int $expectedTenantId,
        int $attemptedTenantId,
        int $responseStatus,
    ): void {
        if ($expectedTenantId === $attemptedTenantId || $responseStatus >= 400) {
            return;
        }

        Log::critical('Cross-tenant isolation synthetic probe unexpectedly succeeded.', [
            'security_event' => 'tenancy.cross_tenant_success',
            'probe' => $probe,
            'expected_tenant_id' => $expectedTenantId,
            'attempted_tenant_id' => $attemptedTenantId,
            'response_status' => $responseStatus,
        ]);
    }
}
