<?php

declare(strict_types=1);

namespace Modules\Settings\App\Events;

final readonly class FeatureReleaseCompleted
{
    public function __construct(public string $key, public int $rolloutId, public int $policyRevision) {}
}
