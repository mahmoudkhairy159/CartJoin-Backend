<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use DateTimeInterface;
use Illuminate\Database\Query\Builder;

interface GiftCardSecurityRepositoryInterface
{
    public function recordProof(int $tenantId, array $event): void;

    public function proofFailuresSince(int $tenantId, DateTimeInterface $since): Builder;

    public function pruneProofsBefore(int $tenantId, DateTimeInterface $before): void;

    public function movementsSince(int $tenantId, DateTimeInterface $since): Builder;

    public function migrationCounts(?int $tenantId): array;
}
