<?php

declare(strict_types=1);

namespace Modules\Core\App\Contracts;

use Modules\Core\App\Enums\ImportTemplateScope;

interface ImportTemplateServiceInterface
{
    /** @return list<array{key: string, name: string, filename: string, download_url: string}> */
    public function catalogue(ImportTemplateScope $scope): array;

    /** Returns null for keys outside this guard's catalogue. */
    public function path(ImportTemplateScope $scope, string $key): ?string;
}
