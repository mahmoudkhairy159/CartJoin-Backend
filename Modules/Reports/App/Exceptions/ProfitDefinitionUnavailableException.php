<?php

declare(strict_types=1);

namespace Modules\Reports\App\Exceptions;

final class ProfitDefinitionUnavailableException extends \RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('Profit report export is unavailable: '.$reason);
    }
}
