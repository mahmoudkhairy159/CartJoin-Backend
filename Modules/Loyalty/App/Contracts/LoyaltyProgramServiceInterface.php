<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Contracts;

interface LoyaltyProgramServiceInterface
{
    public function showProgram(int $tenantId): array;

    public function upsertProgram(int $tenantId, int $actorId, array $data): array;

    public function listVersions(int $tenantId, array $filters = [], int $perPage = 15): array;

    public function showVersion(int $tenantId, string $versionPublicId): array;

    public function createDraftVersion(int $tenantId, int $actorId, array $rules): array;

    public function activateVersion(int $tenantId, int $actorId, string $versionPublicId): array;

    public function pauseProgram(int $tenantId, int $actorId): array;

    public function resumeProgram(int $tenantId, int $actorId): array;

    public function beginWindDown(int $tenantId, int $actorId, array $data): array;

    public function deactivateProgram(int $tenantId, int $actorId): array;

    public function listTiers(int $tenantId, array $filters = [], int $perPage = 15): array;

    public function showTier(int $tenantId, string $tierPublicId): array;

    public function createTier(int $tenantId, int $actorId, array $data): array;

    public function updateTier(int $tenantId, int $actorId, string $tierPublicId, array $data): array;

    public function deactivateTier(int $tenantId, int $actorId, string $tierPublicId): array;
}
