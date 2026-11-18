<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Illuminate\Support\Collection;

interface FulfillmentPublicationRepositoryInterface
{
    public function claim(int $tenantId, int $receiptId): ?array;

    public function mark(int $tenantId, int $receiptId, string $token, string $step): bool;

    public function complete(int $tenantId, int $receiptId, string $token): void;

    public function fail(int $tenantId, int $receiptId, string $token, string $errorClass): void;

    public function due(int $tenantId, int $afterId, int $limit = 200): Collection;
}
