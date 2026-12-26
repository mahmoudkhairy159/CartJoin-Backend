<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

use Modules\Subscription\App\Models\MerchantApplication;

interface ApplicationCorrectionInterface
{
    public function challenge(string $reference, string $phone): array;

    /** Called inside the correction transaction. A failed code consumes an attempt. */
    public function verifiedApplicant(array $identity): ?MerchantApplication;

    public function resubmit(array $data): array;
}
