<?php

declare(strict_types=1);

namespace Modules\Auth\App\Contracts\User;

interface CustomerVerificationDeliveryInterface
{
    public function available(string $destination): bool;

    public function send(string $destination, string $code): bool;
}
