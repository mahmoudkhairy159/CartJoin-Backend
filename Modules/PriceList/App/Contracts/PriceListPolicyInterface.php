<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Contracts;

use DateTimeInterface;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Models\PriceListVersion;

interface PriceListPolicyInterface
{
    public function normalizeHeader(array $data, int $tenantId, PriceList|PriceListVersion|null $existing = null): array;

    public function effectiveState(PriceList|PriceListVersion $list, ?DateTimeInterface $evaluatedAt = null): string;

    public function localDate(int $tenantId, DateTimeInterface $evaluatedAt): string;

    public function timezoneName(int $tenantId): string;

    public function isPrioritySelectionEnabled(int $tenantId): bool;

    public function shouldCompareSelection(int $tenantId): bool;

    public function usesLegacyGroupSelection(int $tenantId): bool;

    public function loadedGroupName(PriceList|PriceListVersion $list): ?string;
}
