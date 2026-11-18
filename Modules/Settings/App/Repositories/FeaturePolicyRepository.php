<?php

declare(strict_types=1);

namespace Modules\Settings\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Modules\Settings\App\Contracts\FeaturePolicyRepositoryInterface;
use Modules\Settings\App\Models\FeaturePolicyCustomerOverride;
use Modules\Settings\App\Models\FeaturePolicyDefault;
use Modules\Settings\App\Models\FeaturePolicyVendorOverride;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Prettus\Repository\Eloquent\BaseRepository;

final class FeaturePolicyRepository extends BaseRepository implements FeaturePolicyRepositoryInterface
{
    public function model(): string
    {
        return FeaturePolicyDefault::class;
    }

    public function lockTenant(int $tenantId): void
    {
        if (DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first(['id']) === null) {
            throw new ModelNotFoundException;
        }
    }

    public function defaults(int $tenantId): array
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)
            ->get(['feature_key', 'master_enabled', 'default_enabled'])
            ->keyBy('feature_key')->toArray();
    }

    public function saveDefault(int $tenantId, string $key, bool $masterEnabled, bool $defaultEnabled): void
    {
        $this->model->newQuery()->where('tenant_id', $tenantId)->updateOrCreate(
            ['tenant_id' => $tenantId, 'feature_key' => $key],
            ['master_enabled' => $masterEnabled, 'default_enabled' => $defaultEnabled],
        );
    }

    public function subject(int $tenantId, string $audience, int $subjectId): ?object
    {
        [$query, $idColumn] = $this->subjectQuery($tenantId, $audience);

        return $query->where($idColumn, $subjectId)->first();
    }

    public function subjects(int $tenantId, string $audience, string $search): array
    {
        [$query, $idColumn, $nameColumns] = $this->subjectQuery($tenantId, $audience);
        if ($search !== '') {
            $pattern = '%'.mb_strtolower($search).'%';
            $query->where(function (QueryBuilder $subjects) use ($idColumn, $nameColumns, $pattern, $search): void {
                foreach ($nameColumns as $column) {
                    $subjects->orWhereRaw('LOWER('.$column.') LIKE ?', [$pattern]);
                }
                if (ctype_digit($search)) {
                    $subjects->orWhere($idColumn, (int) $search);
                }
            });
        }

        return $query->orderBy('name')->orderBy($idColumn)->limit(25)->get()->all();
    }

    public function overrides(int $tenantId, string $audience, string $key, array $subjectIds): array
    {
        [$query, $subjectColumn] = $this->overrideQuery($tenantId, $audience);

        return $query->where('feature_key', $key)->whereIn($subjectColumn, $subjectIds)
            ->pluck('enabled', $subjectColumn)->all();
    }

    public function subjectOverrides(int $tenantId, string $audience, int $subjectId): array
    {
        [$query, $subjectColumn] = $this->overrideQuery($tenantId, $audience);

        return $query->where($subjectColumn, $subjectId)->pluck('enabled', 'feature_key')->all();
    }

    public function saveOverride(int $tenantId, string $audience, string $key, int $subjectId, ?bool $enabled): void
    {
        [$query, $subjectColumn] = $this->overrideQuery($tenantId, $audience);
        $query->where('feature_key', $key);
        if ($enabled === null) {
            $query->where($subjectColumn, $subjectId)->delete();

            return;
        }

        $query->updateOrCreate(
            ['tenant_id' => $tenantId, $subjectColumn => $subjectId, 'feature_key' => $key],
            ['enabled' => $enabled],
        );
    }

    /** @return array{Builder, string} */
    private function overrideQuery(int $tenantId, string $audience): array
    {
        [$model, $column] = match ($audience) {
            'vendor' => [FeaturePolicyVendorOverride::class, 'vendor_id'],
            'customer' => [FeaturePolicyCustomerOverride::class, 'user_id'],
        };

        return [$model::query()->where('tenant_id', $tenantId), $column];
    }

    /** @return array{QueryBuilder, string, list<string>} */
    private function subjectQuery(int $tenantId, string $audience): array
    {
        if ($audience === 'vendor') {
            $query = DB::table('tenant_vendors')
                ->join('vendors', 'vendors.id', '=', 'tenant_vendors.vendor_id')
                ->leftJoin('vendor_translations as localized', function (JoinClause $join): void {
                    $join->on('localized.vendor_id', '=', 'vendors.id')->where('localized.locale', app()->getLocale());
                })
                ->leftJoin('vendor_translations as fallback', function (JoinClause $join): void {
                    $join->on('fallback.vendor_id', '=', 'vendors.id')->where('fallback.locale', config('app.fallback_locale', 'en'));
                })
                ->where('tenant_vendors.tenant_id', $tenantId)
                ->selectRaw('tenant_vendors.vendor_id AS id, COALESCE(localized.name, fallback.name, vendors.slug) AS name')
                ->selectRaw('CASE WHEN tenant_vendors.status = ? AND vendors.is_active = 1 THEN 1 ELSE 0 END AS eligible',
                    [TenantVendorStatus::APPROVED->value]);

            return [$query, 'tenant_vendors.vendor_id', ['localized.name', 'fallback.name', 'vendors.slug']];
        }

        $query = DB::table('tenant_customers')
            ->join('users', 'users.id', '=', 'tenant_customers.user_id')
            ->where('tenant_customers.tenant_id', $tenantId)
            ->selectRaw('tenant_customers.user_id AS id, users.name AS name')
            ->selectRaw('CASE WHEN tenant_customers.is_active = 1 AND tenant_customers.blocked = 0 AND users.is_active = 1 AND users.blocked = 0 AND users.deleted_by_user_at IS NULL THEN 1 ELSE 0 END AS eligible');

        return [$query, 'tenant_customers.user_id', ['users.name']];
    }
}
