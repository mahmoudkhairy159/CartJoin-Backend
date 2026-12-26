<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Contracts;

use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;

interface TenantRoleRepositoryInterface extends CrudRepositoryInterface
{
    public function usesName(int $tenantId, string $locale, string $name, ?int $exceptId = null): bool;
}
