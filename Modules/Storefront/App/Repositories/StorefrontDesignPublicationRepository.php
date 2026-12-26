<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Storefront\App\Contracts\StorefrontDesignPublicationRepositoryInterface;
use Modules\Storefront\App\Enums\StorefrontPublicationScope;
use Modules\Storefront\App\Models\StorefrontDesign;
use Modules\Storefront\App\Models\StorefrontDesignPublication;
use Prettus\Repository\Eloquent\BaseRepository;

/** @property StorefrontDesignPublication $model */
class StorefrontDesignPublicationRepository extends BaseRepository implements StorefrontDesignPublicationRepositoryInterface
{
    public function model(): string
    {
        return StorefrontDesignPublication::class;
    }

    public function listForScope(int $tenantId, StorefrontPublicationScope $scope): Collection
    {
        return $this->scoped($tenantId, $scope)->orderByDesc('revision')
            ->get(['id', 'revision', 'scope', 'actor_id', 'published_at']);
    }

    public function findForScope(int $tenantId, int $id, StorefrontPublicationScope $scope): StorefrontDesignPublication
    {
        return $this->scoped($tenantId, $scope)->whereKey($id)->firstOrFail();
    }

    public function baselineExists(int $tenantId): bool
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)
            ->where('scope', StorefrontPublicationScope::BASELINE->value)->exists();
    }

    public function record(StorefrontDesign $design, StorefrontPublicationScope $scope, array $legacy, ?int $actorId = null): void
    {
        $publication = $this->model->newQuery()->create([
            'tenant_id' => (int) $design->tenant_id,
            'revision' => $design->revision,
            'scope' => $scope,
            'actor_id' => $actorId,
            'snapshot' => ['design' => $design->published, 'legacy' => $legacy],
            'published_at' => now(),
        ]);
        if (! $publication->exists) {
            throw new \RuntimeException('StorefrontDesignPublication write was rejected.');
        }
    }

    private function scoped(int $tenantId, StorefrontPublicationScope $scope): Builder
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)
            ->whereIn('scope', [StorefrontPublicationScope::BASELINE->value, $scope->value]);
    }
}
