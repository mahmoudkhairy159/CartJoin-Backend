<?php

declare(strict_types=1);

namespace Modules\Core\App\Contracts;

interface CoreConfigRepositoryInterface
{
    public function getConfigs(): array;

    public function getValue(string $key): string|bool|float|int|null;

    public function updateConfigs($requestConfigs, ?int $expectedRevision = null): bool;

    public function getAllTenantConfigs(): array;

    public function getAllClientConfigs(): array;

    public function getWebTenantConfigs(): array;

    public function getMobileTenantConfigs(): array;

    public function getWebClientConfigs(): array;

    public function getMobileClientConfigs(): array;

    public function getClientTermsConfigs(): array;

    public function getTenantTermsConfigs(): array;
}
