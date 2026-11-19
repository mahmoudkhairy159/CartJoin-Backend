<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

use Carbon\CarbonImmutable;
use Modules\Subscription\App\Models\MerchantApplication;

interface MerchantApplicationLifecycleRepositoryInterface
{
    public function submitted(MerchantApplication $application): void;

    public function rejected(MerchantApplication $application): void;

    public function provisioned(MerchantApplication $application): void;

    public function batch(?int $tenantId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $asOf, int $afterId, int $limit): array;

    public function summaries(array $applicationIds, CarbonImmutable $asOf): array;

    public function coverage(?int $tenantId, CarbonImmutable $asOf, ?CarbonImmutable $from = null): array;
}
