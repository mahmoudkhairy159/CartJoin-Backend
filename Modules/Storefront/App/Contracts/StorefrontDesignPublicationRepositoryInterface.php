<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Storefront\App\Enums\StorefrontPublicationScope;
use Modules\Storefront\App\Models\StorefrontDesign;
use Modules\Storefront\App\Models\StorefrontDesignPublication;

interface StorefrontDesignPublicationRepositoryInterface
{
    public function listForScope(int $tenantId, StorefrontPublicationScope $scope): Collection;

    public function findForScope(int $tenantId, int $id, StorefrontPublicationScope $scope): StorefrontDesignPublication;

    public function baselineExists(int $tenantId): bool;

    public function record(StorefrontDesign $design, StorefrontPublicationScope $scope, array $legacy, ?int $actorId = null): void;
}
