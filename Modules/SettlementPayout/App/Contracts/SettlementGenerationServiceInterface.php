<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Modules\SettlementPayout\App\DTOs\SettlementGenerationData;
use Modules\SettlementPayout\App\DTOs\SettlementGenerationResult;

/**
 * Transactional, idempotent settlement generation. Consumes Commission's
 * public settlement contract; never queries sibling models directly.
 */
interface SettlementGenerationServiceInterface
{
    /**
     * Close a due period into an immutable statement. Idempotent under
     * repetition and concurrency (one statement per period).
     */
    public function generate(SettlementGenerationData $data): SettlementGenerationResult;
}
