<?php

declare(strict_types=1);

namespace Modules\Banner\App\Contracts;

use Modules\Banner\App\Enums\BannerDestinationType;

interface BannerDestinationServiceInterface
{
    /**
     * @return list<array{id: int, label: string, url: string}>
     */
    public function options(int $tenantId, BannerDestinationType $type, ?string $search = null, ?int $id = null): array;

    public function prepareWrite(array $data, int $tenantId): array;

    public function publicUrl(int $tenantId, ?BannerDestinationType $type, ?int $id, ?string $manualUrl): ?string;
}
