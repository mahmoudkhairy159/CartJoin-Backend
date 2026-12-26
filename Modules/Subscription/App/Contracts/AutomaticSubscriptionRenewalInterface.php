<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

interface AutomaticSubscriptionRenewalInterface
{
    public function state(int $tenantId): array;

    public function update(int $tenantId, int $actorId, bool $enable, ?int $invoiceId): array;
}
