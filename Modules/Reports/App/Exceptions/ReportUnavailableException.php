<?php

declare(strict_types=1);

namespace Modules\Reports\App\Exceptions;

use RuntimeException;

class ReportUnavailableException extends RuntimeException
{
    public function __construct(public readonly string $reportType)
    {
        parent::__construct("Report '{$reportType}' is not yet available.");
    }
}
