<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Vendor\App\Models\VendorDocument;

interface VendorDocumentRepositoryInterface extends CrudRepositoryInterface
{
    public function lockForReview(int $id): VendorDocument;

    public function listByVendorId(
        int $vendorId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Builder;

    public function findOneByVendorId(int $vendorId, int $id, array $with = []): ?VendorDocument;

    public function updateStatus(VendorDocument $record, array $changes): void;
}
