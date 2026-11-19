<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

interface StorefrontDesignRevisionInterface
{
    /** Advance the revision in the caller's write transaction before locking banners. */
    public function advanceRevision(int $tenantId): void;
}
