<?php

declare(strict_types=1);

namespace Modules\Reports\App\DTOs;

/** A verified, actor-bound private artifact: absolute local path plus a sanitized attachment name. */
final readonly class ReportExportDownload
{
    public function __construct(public string $path, public string $filename) {}
}
