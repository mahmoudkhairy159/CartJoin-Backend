<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Contracts;

use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface VendorServiceInterface extends BaseServiceInterface
{
    public function findBySlug(string $slug);

    public function toggleIsActive(int $id): bool;
}
