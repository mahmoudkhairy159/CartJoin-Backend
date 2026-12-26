<?php

declare(strict_types=1);

namespace Modules\Seo\App\Contracts;

interface StorefrontRedirectResolverInterface
{
    public function resolve(int $tenantId, string $url, bool $track = false): ?array;
}
