<?php

declare(strict_types=1);

namespace Modules\Auth\App\Contracts;

interface CustomerAuthPolicyInterface
{
    public function capabilities(): array;
}
