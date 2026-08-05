<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\DTOs;

use Modules\SettlementPayout\App\Models\Settlement;

/**
 * Outcome of an idempotent generation request.
 *  created      — a new statement was closed
 *  existing     — a statement for this period already existed (no-op)
 *  no-activity  — ad-hoc request with no eligible sources (no statement)
 *  zero         — scheduled period with no activity produced a zero audit statement
 */
final readonly class SettlementGenerationResult
{
    public function __construct(
        public string $outcome,   // created|existing|no-activity|zero
        public ?Settlement $settlement = null,
    ) {}

    public static function created(Settlement $settlement): self
    {
        return new self('created', $settlement);
    }

    public static function existing(Settlement $settlement): self
    {
        return new self('existing', $settlement);
    }

    public static function noActivity(): self
    {
        return new self('no-activity');
    }

    public static function zero(Settlement $settlement): self
    {
        return new self('zero', $settlement);
    }
}
