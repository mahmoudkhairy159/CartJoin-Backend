<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Contracts;

use Modules\Invoice\App\DTOs\CheckoutResult;

interface OrderDraftServiceInterface
{
    public function list(int $tenantId): array;

    public function create(int $tenantId, int $actorId, array $input): array;

    public function revoke(int $tenantId, string $id): array;

    public function deliverReminder(int $tenantId, int $reminderId): void;

    public function showForBuyer(int $tenantId, int $buyerId, string $id): array;

    public function quoteForBuyer(int $tenantId, int $buyerId, string $id, array $input): array;

    public function confirm(int $tenantId, int $buyerId, string $id, array $input): CheckoutResult;
}
