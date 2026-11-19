<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Contracts;

use Illuminate\Http\UploadedFile;
use Modules\PriceList\App\Models\PriceListCsvRun;

interface PriceListCsvServiceInterface
{
    public function startImport(int $listId, int $expectedRevision, UploadedFile $file): PriceListCsvRun;

    public function showImport(int $listId, string $runId): PriceListCsvRun;

    public function applyImport(int $listId, string $runId, int $expectedRevision): PriceListCsvRun;

    public function startExport(int $listId, int $expectedRevision): PriceListCsvRun;

    public function showExport(int $listId, string $runId): PriceListCsvRun;

    /** @return array{filename: string, contents: string} */
    public function download(int $listId, string $runId): array;

    public function run(string $runId, int $tenantId): void;

    public function fail(string $runId, int $tenantId): void;
}
