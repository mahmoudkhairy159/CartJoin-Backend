<?php

declare(strict_types=1);

namespace Modules\Settings\App\Contracts;

interface FeatureReleaseServiceInterface
{
    public function allows(?int $tenantId): bool;

    public function assertAvailable(int $tenantId): void;

    public function detail(): array;

    public function preview(int $tenantId, ?array $candidate = null): array;

    public function save(array $values, string $reason, int $revision): void;

    public function restore(int $entry, string $reason, int $revision): void;
}
