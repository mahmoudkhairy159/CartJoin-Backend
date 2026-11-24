<?php

declare(strict_types=1);

namespace Modules\Core\App\Contracts;

interface QueueOperationReference
{
    public function operationReference(): ?string;
}
