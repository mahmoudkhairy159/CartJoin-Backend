<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Services\Stages;

use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Pricing\App\DTOs\PriceQuote;

/**
 * Internal contract for each pipeline stage. Stages are composed by
 * PriceResolver; each stage receives the upstream quote and returns a new
 * immutable quote, recording provenance in the source metadata.
 *
 * Stages obtain scoped data through repository and module service contracts.
 */
interface PriceStage
{
    public function __invoke(PriceQuote $quote, PriceContext $ctx): PriceQuote;
}
