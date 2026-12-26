<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Contracts;

use Modules\BaseModule\App\Models\PlatformSpreadsheetJob;

interface PlatformSpreadsheetJobRepositoryInterface
{
    public function enqueue(PlatformSpreadsheetJob $job): void;

    /**
     * @template T of PlatformSpreadsheetJob
     *
     * @param  class-string<T>  $model
     * @return T|null
     */
    public function owned(string $model, string $publicId, ?int $requesterId): ?PlatformSpreadsheetJob;
}
