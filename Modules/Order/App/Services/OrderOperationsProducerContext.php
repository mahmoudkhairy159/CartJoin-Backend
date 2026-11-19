<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use Illuminate\Support\Facades\DB;

/** Scoped only around verified internal producers, never hydrated from request attributes. */
final class OrderOperationsProducerContext
{
    private int $systemDepth = 0;

    private int $noHandoffDepth = 0;

    public function checkedNoHandoff(): bool
    {
        return $this->noHandoffDepth > 0;
    }

    public function noHandoff(callable $producer): mixed
    {
        $this->noHandoffDepth++;
        try {
            return $producer();
        } finally {
            $this->noHandoffDepth--;
        }
    }

    private array $placements = [];

    public function rememberPlacement(int $tenantId, int $orderId): void
    {
        $this->placements[$tenantId.':'.$orderId] = DB::transactionLevel();
    }

    public function ownsPlacement(int $tenantId, int $orderId): bool
    {
        $level = $this->placements[$tenantId.':'.$orderId] ?? null;

        return $level !== null && $level > 0 && DB::transactionLevel() >= $level;
    }

    public function clearPlacements(): void
    {
        $this->placements = [];
    }

    public function leaveTransaction(int $remainingLevel): void
    {
        $this->placements = array_filter($this->placements, fn (int $createdLevel): bool => $createdLevel <= $remainingLevel);
    }

    public function isSystem(): bool
    {
        return $this->systemDepth > 0;
    }

    public function system(callable $producer): mixed
    {
        $this->systemDepth++;
        try {
            return $producer();
        } finally {
            $this->systemDepth--;
        }
    }
}
