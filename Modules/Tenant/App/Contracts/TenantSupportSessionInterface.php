<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Contracts;

use Modules\Admin\App\Models\Admin;
use Modules\Tenant\App\Models\TenantSupportSession;

interface TenantSupportSessionInterface
{
    public function open(int $tenantId, Admin $requester, string $reason): TenantSupportSession;

    public function view(int $tenantId, string $sessionId, Admin $requester): array;

    public function revoke(int $tenantId, string $sessionId, Admin $requester): void;
}
