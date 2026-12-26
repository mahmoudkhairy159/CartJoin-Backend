<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Inventory\App\Contracts\InventoryLocationServiceInterface;
use Modules\Inventory\App\Exceptions\InventoryLocationRetained;
use Modules\Inventory\App\Repositories\InventoryLocationRepository;

class InventoryLocationService extends BaseService implements InventoryLocationServiceInterface
{
    public function __construct(
        private readonly InventoryLocationRepository $repository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->repository;
    }

    public function createOne(array $data): Model
    {
        return parent::createOne($this->withTranslatedNames($data));
    }

    public function updateOne(array $data, int $id): bool
    {
        $clearArabic = array_key_exists('ar', $data['name'] ?? []) && $data['name']['ar'] === null;
        $attributes = $this->withTranslatedNames($data);
        if (! $clearArabic) {
            return parent::updateOne($attributes, $id);
        }

        // The translation's name column is non-nullable. Clearing the optional
        // Arabic name removes that translation, while omitting it preserves it.
        return DB::transaction(function () use ($attributes, $id): bool {
            $this->repository->clearArabicName($id);

            return parent::updateOne($attributes, $id);
        });
    }

    private function withTranslatedNames(array $data): array
    {
        // The location API accepts name[locale]. Astrotomic expects locale[name].
        $names = $data['name'] ?? [];
        unset($data['name']);
        foreach (['en', 'ar'] as $locale) {
            if (isset($names[$locale])) {
                $data[$locale]['name'] = $names[$locale];
            }
        }

        return $data;
    }

    public function deleteOne(int $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $location = $this->repository->findOrFail($id);
            $tenantId = (int) $location->tenant_id;
            $context = app(TenantContextInterface::class)->id();
            abort_if($context !== null && $context !== $tenantId, 404);
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
            if ($this->repository->hasHistory($tenantId, $id)) {
                throw new InventoryLocationRetained(__('inventory::transfer.location_retained'));
            }

            return parent::deleteOne($id);
        }, 3);
    }
}
