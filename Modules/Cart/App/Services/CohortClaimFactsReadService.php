<?php

declare(strict_types=1);

namespace Modules\Cart\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Modules\Cart\App\Contracts\CohortClaimFactsReadInterface;
use Modules\Cart\App\Contracts\CohortClaimFactsRepositoryInterface;

final readonly class CohortClaimFactsReadService implements CohortClaimFactsReadInterface
{
    public function __construct(private CohortClaimFactsRepositoryInterface $repository, private TenantContextInterface $context) {}

    public function owner(int $tenantId, int $orderId, string $asOf): ?array
    {
        abort_unless($this->context->id() === $tenantId || ! $this->context->check(), 404);

        return $this->repository->owner($tenantId, $orderId, $asOf);
    }
}
