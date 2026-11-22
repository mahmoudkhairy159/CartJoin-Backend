<?php

declare(strict_types=1);

namespace Modules\Settings\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Settings\App\Models\FeatureRelease;
use Modules\Settings\App\Support\FlashSaleRelease;
use Modules\Tenant\App\Models\Tenant;

final class FeatureReleaseRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return FeatureRelease::class;
    }

    public function policy(bool $lock = false): ?FeatureRelease
    {
        return FeatureRelease::query()->useWritePdo()->where('key', FlashSaleRelease::KEY)
            ->when($lock, fn ($query) => $query->sharedLock())->first();
    }

    public function savePolicy(array $values): void
    {
        FeatureRelease::query()->updateOrCreate(['key' => FlashSaleRelease::KEY], $values);
    }

    public function tenantExists(int $tenantId): bool
    {
        return Tenant::query()->active()->whereKey($tenantId)->exists();
    }

    public function existingTenantIds(array $ids): array
    {
        return Tenant::withoutActiveScope()->whereKey($ids)->pluck('id')->map('intval')->all();
    }
}
