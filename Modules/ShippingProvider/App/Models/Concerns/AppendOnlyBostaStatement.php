<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Models\Concerns;

use LogicException;

trait AppendOnlyBostaStatement
{
    protected static function bootAppendOnlyBostaStatement(): void
    {
        static::updating(fn () => throw new LogicException('COD statement evidence is append-only.'));
        static::deleting(fn () => throw new LogicException('COD statement evidence is retained.'));
    }
}
