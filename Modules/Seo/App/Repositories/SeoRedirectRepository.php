<?php

declare(strict_types=1);

namespace Modules\Seo\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Seo\App\Contracts\SeoRedirectRepositoryInterface;
use Modules\Seo\App\Models\SeoRedirect;
use Modules\Seo\App\Support\RedirectUrl;
use Modules\Tenant\App\Models\Tenant;

class SeoRedirectRepository extends CustomBaseRepository implements SeoRedirectRepositoryInterface
{
    public function model(): string
    {
        return SeoRedirect::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function create(array $data): SeoRedirect
    {
        $redirect = new SeoRedirect($data);
        $this->persistRule($redirect);

        return $redirect;
    }

    public function lockTenant(int $tenantId): void
    {
        Tenant::withoutActiveScope()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
    }

    /** @return Collection<int, SeoRedirect> */
    public function rules(int $tenantId): Collection
    {
        return $this->tenantQuery($tenantId)->orderBy('id')->get();
    }

    public function findActiveByPath(int $tenantId, string $path): ?SeoRedirect
    {
        $keys = RedirectUrl::keys($path);
        $legacyPaths = array_unique([$path, RedirectUrl::pathname($path)]);
        $rules = $this->tenantQuery($tenantId)->where('is_active', 1)
            ->where(fn (Builder $query) => $query->whereIn('from_path_key', $keys)
                ->orWhere(fn (Builder $legacy) => $legacy->whereNull('from_path_key')->whereIn('from_path', $legacyPaths)))
            ->orderBy('id')->get();

        foreach ($keys as $key) {
            foreach ($rules as $rule) {
                $source = RedirectUrl::relative($rule->from_path);
                if ($source !== null && ($rule->from_path_key ?? RedirectUrl::keys($source)[0]) === $key) {
                    return $rule;
                }
            }
        }

        return null;
    }

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->tenantQuery($tenantId)->filter($filters)->latest()->paginate(ApiPagination::limit($perPage));
    }

    /** @return iterable<SeoRedirect> */
    public function exportForTenant(int $tenantId): iterable
    {
        return $this->tenantQuery($tenantId)->lazyById();
    }

    /** @return Collection<int, SeoRedirect> */
    public function recentActiveForDiagnostics(int $tenantId): Collection
    {
        return $this->tenantQuery($tenantId)->where('is_active', 1)->latest('updated_at')->limit(50)->get();
    }

    public function findForTenant(int $tenantId, int $redirectId): ?SeoRedirect
    {
        return $this->tenantQuery($tenantId)->find($redirectId);
    }

    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return SeoRedirect::withoutActiveScope()->filter($filters)->latest()->paginate(ApiPagination::limit($perPage));
    }

    public function findGlobal(int $redirectId): ?SeoRedirect
    {
        return SeoRedirect::withoutActiveScope()->find($redirectId);
    }

    private function tenantQuery(int $tenantId): Builder
    {
        return SeoRedirect::withoutActiveScope()->where('tenant_id', $tenantId);
    }

    public function persistRule(SeoRedirect $rule): void
    {
        if (! $rule->save()) {
            throw new \RuntimeException('Unable to persist the redirect.');
        }
    }

    public function removeRule(SeoRedirect $rule): void
    {
        if (! $rule->delete()) {
            throw new \RuntimeException('Failed to delete SEO redirect.');
        }
    }

    public function recordHit(int $tenantId, int $id): void
    {
        $this->tenantQuery($tenantId)->whereKey($id)->where('is_active', 1)->increment('hit_count');
    }
}
