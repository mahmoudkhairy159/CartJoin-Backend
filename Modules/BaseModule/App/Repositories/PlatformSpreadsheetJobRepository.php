<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Repositories;

use Modules\BaseModule\App\Contracts\PlatformSpreadsheetJobRepositoryInterface;
use Modules\BaseModule\App\Models\PlatformSpreadsheetJob;
use RuntimeException;

final class PlatformSpreadsheetJobRepository implements PlatformSpreadsheetJobRepositoryInterface
{
    public function enqueue(PlatformSpreadsheetJob $job): void
    {
        if ($job->exists || $job->requester_id < 1 || ! $job->save()) {
            throw new RuntimeException('Unable to persist the spreadsheet request.');
        }
    }

    /**
     * @template T of PlatformSpreadsheetJob
     *
     * @param  class-string<T>  $model
     * @return T|null
     */
    public function owned(string $model, string $publicId, ?int $requesterId): ?PlatformSpreadsheetJob
    {
        if ($requesterId < 1 || ! is_subclass_of($model, PlatformSpreadsheetJob::class)) {
            return null;
        }

        return $model::query()->where('public_id', $publicId)->where('requester_id', $requesterId)->first();
    }
}
