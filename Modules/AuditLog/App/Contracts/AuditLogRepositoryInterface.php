<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\AuditLog\App\Models\AuditLog;

interface AuditLogRepositoryInterface
{
    public function recordTransactional(?int $tenantId, string $event, Model $subject, array $properties = [], ?Model $actor = null): void;

    public function getAllForAdmin(array $filters = []): Builder;

    public function findForAdmin(int|string $id): ?AuditLog;

    public function getAllForTenant(int $tenantId, array $filters = []): Builder;

    public function findForTenant(int $tenantId, int|string $id): ?AuditLog;
}
