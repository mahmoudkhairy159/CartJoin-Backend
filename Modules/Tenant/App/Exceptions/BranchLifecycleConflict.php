<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Exceptions;

use RuntimeException;

final class BranchLifecycleConflict extends RuntimeException
{
    public function __construct(string $message, public readonly array $blockers = [])
    {
        parent::__construct($message);
    }
}
