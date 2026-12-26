<?php

declare(strict_types=1);

namespace Modules\Tax\App\Services;

use Modules\Tax\App\Contracts\TaxRepositoryInterface;
use Modules\Tax\App\Contracts\TaxResolverInterface;

// Pricing consumes the most recent active rate in its original decimal representation.
class TaxResolverService implements TaxResolverInterface
{
    public function __construct(private readonly TaxRepositoryInterface $taxes) {}

    public function resolveRate(int $tenantId): ?string
    {
        $tax = $this->taxes->latestActive($tenantId);

        return $tax ? (string) $tax->rate : null;
    }
}
