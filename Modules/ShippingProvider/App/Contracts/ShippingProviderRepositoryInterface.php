<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\ShippingProvider\App\Models\ShippingProvider;

interface ShippingProviderRepositoryInterface
{
    public function findProvider(int $providerId): ShippingProvider;

    public function adminDetail(int $id): ShippingProvider;

    public function loadActivityDates(ShippingProvider $provider): void;

    public function labelledShipmentCounts(int $providerId): Collection;

    public function availableForTenant(int $tenantId, string $search, int $perPage): LengthAwarePaginator;

    public function hasWebhookEvidence(int $id): bool;

    public function lockProvider(int $id): ShippingProvider;

    public function hasBostaBookingEvidence(int $id): bool;
}
