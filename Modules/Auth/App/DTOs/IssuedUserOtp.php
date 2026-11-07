<?php

declare(strict_types=1);

namespace Modules\Auth\App\DTOs;

final readonly class IssuedUserOtp
{
    public function __construct(
        public string $code,
        public int $validForMinutes,
    ) {}
}
