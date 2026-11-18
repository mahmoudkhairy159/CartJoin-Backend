<?php

declare(strict_types=1);

namespace Modules\Settings\App\Contracts;

interface FeaturePolicyRepositoryInterface
{
    public function lockTenant(int $tenantId): void;

    public function defaults(int $tenantId): array;

    public function saveDefault(int $tenantId, string $key, bool $masterEnabled, bool $defaultEnabled): void;

    public function subject(int $tenantId, string $audience, int $subjectId): ?object;

    public function subjects(int $tenantId, string $audience, string $search): array;

    public function overrides(int $tenantId, string $audience, string $key, array $subjectIds): array;

    /** @return array<string, bool> */
    public function subjectOverrides(int $tenantId, string $audience, int $subjectId): array;

    public function saveOverride(int $tenantId, string $audience, string $key, int $subjectId, ?bool $enabled): void;
}
