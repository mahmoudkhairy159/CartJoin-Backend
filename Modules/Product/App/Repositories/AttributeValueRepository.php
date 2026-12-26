<?php

declare(strict_types=1);

namespace Modules\Product\App\Repositories;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Product\App\Contracts\AttributeValueRepositoryInterface;
use Modules\Product\App\Models\AttributeValue;

class AttributeValueRepository extends CustomBaseRepository implements AttributeValueRepositoryInterface
{
    public function model(): string
    {
        return AttributeValue::class;
    }

    /** Attribute values inherit the store from the parent, including base CRUD reads and writes. */
    protected function applyTenantPredicate(Builder $query): Builder
    {
        $tenantId = app(TenantContextInterface::class)->id() ?? throw new TenantContextMissing(static::class);

        return $query->whereHas('attribute', fn (Builder $attribute) => $attribute->where('tenant_id', $tenantId));
    }

    /** @return Collection<int, AttributeValue> */
    public function listForTenant(string $sortBy, string $direction): Collection
    {
        return $this->applyTenantPredicate($this->model->newQuery())
            ->with('translations')
            ->orderBy($sortBy, $direction)
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  list<int>  $valueIds
     * @return array<int, int>
     */
    public function attributeIdsByValueId(array $valueIds): array
    {
        return $this->applyTenantPredicate($this->model->newQuery())
            ->whereKey($valueIds)
            ->pluck('attribute_id', 'id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }
}
