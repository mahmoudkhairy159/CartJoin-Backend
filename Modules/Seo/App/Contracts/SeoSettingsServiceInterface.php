<?php

declare(strict_types=1);

namespace Modules\Seo\App\Contracts;

use Illuminate\Database\Eloquent\Model;
use Modules\Tenant\App\Models\TenantSetting;

interface SeoSettingsServiceInterface
{
    public function get(int $tenantId): TenantSetting;

    public function update(int $tenantId, array $values, ?Model $actor): TenantSetting;

    public function validateRobots(?string $content): array;
}
