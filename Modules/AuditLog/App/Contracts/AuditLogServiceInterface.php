<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

interface AuditLogServiceInterface
{
    public function record(string $event, Model $model, array $properties = [], ?Model $actor = null): void;

    public function recordTransactional(?int $tenantId, string $event, Model $subject, array $properties = [], ?Model $actor = null): void;

    public function listForAdmin(array $filters = []): Builder;

    public function findForAdmin(int|string $id): ?Model;

    public function listForTenant(int $tenantId, array $filters = []): Builder;

    public function findForTenant(int $tenantId, int|string $id): ?Model;
}
