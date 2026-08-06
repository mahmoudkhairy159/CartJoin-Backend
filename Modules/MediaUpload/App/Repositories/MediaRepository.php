<?php

declare(strict_types=1);

namespace Modules\MediaUpload\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\MediaUpload\App\Models\Media;

class MediaRepository extends CustomBaseRepository
{
    public function model(): string { return Media::class; }
    protected function fileFields(): array { return []; }

    public function findScoped(int $tenantId, int $id, ?int $vendorId = null): ?Media
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)
            ->when($vendorId !== null, fn ($query) => $query->where('vendor_id', $vendorId))
            ->whereKey($id)->first();
    }

    public function listScoped(int $tenantId, ?int $vendorId = null)
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)
            ->when($vendorId !== null, fn ($query) => $query->where('vendor_id', $vendorId))
            ->latest();
    }
}
