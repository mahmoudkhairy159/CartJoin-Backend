<?php

declare(strict_types=1);

namespace Modules\Seo\App\Contracts;

interface SeoRedirectDiagnosticsInterface
{
    public function recordMiss(int $tenantId, string $url): void;

    public function report(int $tenantId): array;
}
