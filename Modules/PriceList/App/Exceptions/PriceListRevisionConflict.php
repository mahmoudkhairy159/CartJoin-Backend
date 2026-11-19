<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Exceptions;

use RuntimeException;

final class PriceListRevisionConflict extends RuntimeException
{
    public function __construct(public readonly int $currentRevision)
    {
        parent::__construct(__('pricelist::app.price-lists.revision-conflict'));
    }
}
