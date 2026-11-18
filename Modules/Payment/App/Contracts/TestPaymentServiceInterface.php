<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Modules\Payment\App\Models\Payment;

interface TestPaymentServiceInterface
{
    public function simulate(int $paymentId, int $userId, string $eventId, string $outcome): Payment;
}
