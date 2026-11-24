<?php

declare(strict_types=1);

namespace Modules\Product\App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final readonly class ProductSlugsChanged implements ShouldDispatchAfterCommit
{
    public function __construct(public int $tenantId) {}
}
