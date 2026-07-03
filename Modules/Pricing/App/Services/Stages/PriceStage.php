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
 * Stages read sibling-module Models directly per Feature 017 Decision #1.
 * Each stage docblock carries a rework seam marker for when its module ships
 * a dedicated resolver service.
 */
interface PriceStage
{
    public function __invoke(PriceQuote $quote, PriceContext $ctx): PriceQuote;
}
