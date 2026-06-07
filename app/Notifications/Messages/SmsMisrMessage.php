<?php

declare(strict_types=1);

namespace App\Notifications\Messages;

class SmsMisrMessage
{
    public function __construct(
        public readonly string $mobile,
        public readonly string $otp
    ) {}
}
