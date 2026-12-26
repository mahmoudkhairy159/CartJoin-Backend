<?php

declare(strict_types=1);

namespace Modules\Refund\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundCommand;

interface RefundSettlementRepositoryInterface
{
    public function lockFinanceScope(int $tenantId): void;

    public function current(Refund $refund, bool $lock = false): ?Refund;

    public function requireCurrent(Refund $refund, bool $lock = false): Refund;

    public function updateLeg(Refund $refund, array $changes): void;

    public function recordCommand(array $attributes): RefundCommand;

    public function recordLine(Refund $refund, array $attributes): void;

    public function recordHistory(Refund $refund, array $attributes): void;

    public function recordEvent(Refund $refund, string $eventType, array $payload): void;

    public function commandByKey(int $tenantId, string $key): ?RefundCommand;

    public function commandFor(Refund $refund): ?RefundCommand;

    public function effectiveLegs(RefundCommand $command): array;

    public function uncertainAmounts(Refund $refund): Collection;

    public function referenceInUse(Refund $refund, string $reference): bool;

    public function hasReplacement(Refund $refund, bool $lock = false): bool;

    public function replacementFor(Refund $refund): ?Refund;

    public function orderedLines(Refund $refund): Collection;

    public function unknownInquiries(Refund $refund): int;

    public function sourceLegs(int $tenantId, int $orderId, string $sourceType, int $sourceId): Collection;
}
