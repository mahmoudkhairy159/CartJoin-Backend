<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Contracts;

interface ManageContractCatalogInterface
{
    public function overview(): array;

    public function save(string $kind, array $data): array;

    public function remove(string $kind, int $id): void;

    public function assignments(int $tenantId, array $input, array $existing = []): array;
}
