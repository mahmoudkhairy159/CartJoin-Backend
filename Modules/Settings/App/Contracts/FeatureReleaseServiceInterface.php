<?php

declare(strict_types=1);

namespace Modules\Settings\App\Contracts;

use Modules\Settings\App\Support\FlashSaleRelease;

interface FeatureReleaseServiceInterface
{
    public function allows(?int $tenantId): bool;

    public function allowsGate(string $gate, ?int $tenantId): bool;

    public function assertAvailable(int $tenantId): void;

    public function detail(string $key = FlashSaleRelease::KEY): array;

    public function preview(int $tenantId, ?array $candidate = null, string $key = FlashSaleRelease::KEY): array;

    public function history(string $key): array;

    public function rollbackPreview(string $key, int $entry): array;
}
