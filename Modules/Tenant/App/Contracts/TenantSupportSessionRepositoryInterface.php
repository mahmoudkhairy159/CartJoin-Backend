<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Contracts;

use Modules\Admin\App\Models\Admin;
use Modules\Tenant\App\Models\TenantSupportSession;

interface TenantSupportSessionRepositoryInterface
{
    public function actor(int $id): Admin;

    public function openFor(int $tenantId, Admin $actor, string $id, string $reason): TenantSupportSession;

    public function activeFor(int $tenantId, string $sessionId, Admin $actor): TenantSupportSession;

    public function counts(int $tenantId): array;

    public function revoke(TenantSupportSession $session): void;
}
