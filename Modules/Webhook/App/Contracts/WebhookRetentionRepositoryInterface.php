<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Contracts;

interface WebhookRetentionRepositoryInterface
{
    /** @return iterable<int> */
    public function tenantIds(): iterable;

    public function prune(int $tenantId): void;
}
