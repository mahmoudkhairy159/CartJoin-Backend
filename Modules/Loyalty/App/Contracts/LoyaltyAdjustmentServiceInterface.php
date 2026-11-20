<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Contracts;

interface LoyaltyAdjustmentServiceInterface
{
    public function list(int $tenantId, array $filters = [], int $perPage = 15): array;

    public function submit(int $tenantId, int $actorId, string $accountPublicId, array $data): array;

    public function approve(int $tenantId, int $actorId, string $adjustmentPublicId, string $decisionNote, bool $stepUpVerified = false): array;

    public function reject(int $tenantId, int $actorId, string $adjustmentPublicId, string $decisionNote, bool $stepUpVerified = false): array;
}
