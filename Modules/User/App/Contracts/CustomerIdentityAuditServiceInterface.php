<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

interface CustomerIdentityAuditServiceInterface
{
    /** Aggregate-only, read-only migration preflight; never a cutover approval. */
    public function audit(): array;
}
