<?php

declare(strict_types=1);

namespace Modules\Reports\App\Contracts;

use Illuminate\Database\Eloquent\Model;
use Modules\Reports\App\Models\ShoppingFunnelExport;
use Modules\Reports\App\Models\ShoppingFunnelGeneration;
use Modules\Tenant\App\Models\Tenant;

interface ShoppingFunnelReportRepositoryInterface
{
    public function scopeKey(?int $tenantId, ?int $vendorId): string;

    public function tenant(int $id): Tenant;

    public function tenantExists(int $id): bool;

    public function vendorApproved(?int $tenantId, ?int $vendorId): bool;

    public function createGeneration(array $identity, array $attributes): ShoppingFunnelGeneration;

    public function latestGeneration(?int $tenantId, ?int $vendorId, string $from, string $to): ?ShoppingFunnelGeneration;

    public function generationForScope(?int $tenantId, ?int $vendorId, string $id): ShoppingFunnelGeneration;

    public function createExport(array $attributes): ShoppingFunnelExport;

    public function exportForScope(?int $tenantId, ?int $vendorId, string $id): ShoppingFunnelExport;

    public function claim(bool $export, int $id): ?Model;

    public function fail(bool $export, Model $work, string $error): void;

    public function lease(bool $export, Model $work): ?Model;

    public function complete(bool $export, Model $work, array $attributes): bool;

    public function publicationLease(ShoppingFunnelGeneration $work): ?ShoppingFunnelGeneration;

    public function snapshot(?int $tenantId, ?int $vendorId, string $from, string $to): ?array;

    public function storeSnapshot(ShoppingFunnelGeneration $work, array $data): void;

    public function recoverWork(): array;

    public function expiredFiles(): array;

    public function clearExpiredFile(int $id, string $publicId): void;

    public function acceptedFile(int $id, string $path): bool;
}
