<?php

declare(strict_types=1);

namespace Modules\Core\App\DTOs;

/** Neutral transport for a bounded page of source-owned retained evidence. */
final readonly class RetainedEvidenceBatch
{
    public function __construct(public array $items, public int $next_cursor, public bool $has_more, public array $coverage) {}
}
