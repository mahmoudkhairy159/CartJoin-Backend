<?php

declare(strict_types=1);

namespace Modules\Seo\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Seo\App\Models\SeoRedirect;

interface SeoRedirectRepositoryInterface
{
    public function create(array $data): SeoRedirect;

    public function lockTenant(int $tenantId): void;

    public function rules(int $tenantId): Collection;

    public function findActiveByPath(int $tenantId, string $path): ?SeoRedirect;

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function exportForTenant(int $tenantId): iterable;

    public function recentActiveForDiagnostics(int $tenantId): Collection;

    public function findForTenant(int $tenantId, int $redirectId): ?SeoRedirect;

    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findGlobal(int $redirectId): ?SeoRedirect;

    public function persistRule(SeoRedirect $rule): void;

    public function removeRule(SeoRedirect $rule): void;

    public function recordHit(int $tenantId, int $id): void;
}
