<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

interface AuditLogServiceInterface
{
    public const EXPORT_LIMIT = 10000;

    public function record(string $event, Model $model, array $properties = [], ?Model $actor = null): void;

    public function recordTransactional(?int $tenantId, string $event, Model $subject, array $properties = [], ?Model $actor = null): void;

    public function listForAdmin(array $filters = []): Builder;

    public function findForAdmin(int|string $id): ?Model;

    public function listForTenant(int $tenantId, array $filters = []): Builder;

    public function findForTenant(int $tenantId, int|string $id): ?Model;

    public function pageForAdmin(array $filters, int $perPage, int $page): LengthAwarePaginator;

    public function pageForTenant(int $tenantId, array $filters, int $perPage, int $page): LengthAwarePaginator;

    public function adminExportIds(array $filters): Collection;

    public function tenantExportRows(int $tenantId, array $filters): Collection;
}
