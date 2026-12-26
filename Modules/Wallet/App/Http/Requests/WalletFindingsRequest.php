<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\Wallet\App\Contracts\WalletReportingServiceInterface;

abstract class WalletFindingsRequest extends ListQueryRequest
{
    /** Successful reads already check scope. Check once on rejected pages as well. */
    protected function assertVisible(?int $tenant): void
    {
        app(WalletReportingServiceInterface::class)->assertRunVisible($tenant, (string) $this->route('run'));
    }
}
