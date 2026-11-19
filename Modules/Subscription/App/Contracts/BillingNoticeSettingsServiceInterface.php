<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

use Modules\Subscription\App\Enums\BillingNoticeMode;

interface BillingNoticeSettingsServiceInterface
{
    public function settings(int $tenantId, int $adminId): array;

    public function update(int $tenantId, int $adminId, BillingNoticeMode $mode, array $delegateIds): array;

    public function challenge(int $tenantId, int $adminId): array;

    public function verify(int $tenantId, int $adminId, string $code): array;

    public function sendChallenge(int $tenantId, int $adminId, string $challengeId, string $code): void;

    public function canReceive(int $tenantId, int $adminId): bool;
}
