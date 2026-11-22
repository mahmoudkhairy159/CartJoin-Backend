<?php

declare(strict_types=1);

namespace Modules\Auth\App\Contracts\User;

interface CustomerVerificationDeliveryInterface
{
    /** @return list<'email'|'sms'> */
    public function availableChannels(): array;

    public function available(string $destination): bool;

    public function send(string $destination, string $code): bool;
}
