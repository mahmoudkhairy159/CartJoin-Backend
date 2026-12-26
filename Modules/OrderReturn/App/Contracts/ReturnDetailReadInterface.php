<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Contracts;

use Modules\OrderReturn\App\Models\ReturnRequest;

interface ReturnDetailReadInterface
{
    public function tenantAction(ReturnRequest $return): ReturnRequest;

    public function tenantIntake(ReturnRequest $return): ReturnRequest;

    public function tenantExchange(ReturnRequest $return): ReturnRequest;

    public function customerDetail(ReturnRequest $return, int $userId): ReturnRequest;

    public function customerCreation(ReturnRequest $return, int $userId): ReturnRequest;
}
