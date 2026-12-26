<?php

declare(strict_types=1);

namespace Modules\Search\App\Contracts;

interface SearchClickServiceInterface
{
    public function record(int $tenantId, int $journeyId, string $proof, int $productId): bool;
}
