<?php

declare(strict_types=1);

namespace Modules\Product\App\Console;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Console\Command;
use Modules\Product\App\Contracts\MerchantOfferEvidenceInterface;

final class ObserveMerchantOfferEligibility extends Command
{
    protected $signature = 'products:observe-merchant-offers';

    protected $description = 'Queue bounded forward observations of merchant catalog eligibility.';

    public function handle(MerchantOfferEvidenceInterface $service, TenantContextInterface $context): int
    {
        $count = $context->central(fn (): int => $service->queueRechecks());
        $this->info('Queued merchant catalog scopes: '.$count);

        return self::SUCCESS;
    }
}
