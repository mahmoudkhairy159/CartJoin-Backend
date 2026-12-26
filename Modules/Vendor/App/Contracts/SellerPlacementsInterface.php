<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Contracts;

use Illuminate\Support\Collection;

interface SellerPlacementsInterface
{
    public function list(int $tenantId, int $linkId): array;

    public function create(int $tenantId, int $linkId, int $actorId, array $data): int;

    public function verify(int $tenantId, int $linkId, int $id, int $actorId, string $reference): void;

    public function cancel(int $tenantId, int $linkId, int $id): void;

    public function visible(int $tenantId): Collection;
}
