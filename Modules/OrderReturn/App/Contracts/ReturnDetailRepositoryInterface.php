<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Contracts;

use Modules\OrderReturn\App\Models\ReturnRequest;

interface ReturnDetailRepositoryInterface
{
    public function loadTenantDetails(ReturnRequest $return, bool $withReceipts = false, bool $withExchange = false): ReturnRequest;

    public function loadCustomerDetails(ReturnRequest $return, bool $withOrderItem): ReturnRequest;
}
