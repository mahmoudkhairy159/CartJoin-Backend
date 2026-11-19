<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Contracts;

interface StaffPriceListPreviewInterface
{
    public function preview(int $tenantId, int $listId, array $input): array;
}
