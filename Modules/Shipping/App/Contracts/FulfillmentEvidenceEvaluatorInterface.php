<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Carbon\CarbonImmutable;
use Modules\Shipping\App\DTOs\FulfillmentAssessment;

interface FulfillmentEvidenceEvaluatorInterface
{
    /** Assess a freshly scoped packing snapshot, retained seal and immutable observations. */
    public function assess(array $snapshot, array $manifest, array $evidence, CarbonImmutable $asOf): FulfillmentAssessment;
}
