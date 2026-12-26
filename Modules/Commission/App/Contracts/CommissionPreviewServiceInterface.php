<?php

declare(strict_types=1);

namespace Modules\Commission\App\Contracts;

interface CommissionPreviewServiceInterface
{
    public function preview(int $tenantId, int $vendorId, array $input): array;
}
