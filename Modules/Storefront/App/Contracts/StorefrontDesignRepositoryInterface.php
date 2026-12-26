<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

use Modules\Storefront\App\Models\StorefrontDesign;

interface StorefrontDesignRepositoryInterface
{
    public function findForTenant(int $tenantId): ?StorefrontDesign;

    public function lockForTenant(int $tenantId): StorefrontDesign;

    public function saveRevision(StorefrontDesign $design, array $changes): void;
}
