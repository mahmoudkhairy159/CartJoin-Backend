<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

interface CustomerIdentityAuditRepositoryInterface
{
    public function summarize(): array;
}
