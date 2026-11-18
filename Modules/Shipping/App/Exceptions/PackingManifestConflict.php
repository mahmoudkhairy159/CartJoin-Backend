<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Exceptions;

final class PackingManifestConflict extends \RuntimeException
{
    public function __construct(string $message)
    {
        parent::__construct($message, 409);
    }
}
