<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

use Carbon\CarbonImmutable;
use Modules\Storefront\App\Models\ShoppingJourney;

interface ShoppingMeasurementRepositoryInterface
{
    public function policy(int $tenantId, bool $lock = false): ?object;

    public function lockTenant(int $tenantId): void;

    public function updatePolicy(int $tenantId, bool $enabled, int $version): void;

    public function byToken(int $tenantId, #[\SensitiveParameter] string $digest, bool $lock = false): ?ShoppingJourney;

    public function journey(int $tenantId, int $id, bool $lock = false): ?ShoppingJourney;

    public function createJourney(array $attributes): ShoppingJourney;

    public function visibleProduct(int $tenantId, int $productId): ?array;

    public function event(int $tenantId, int $journeyId, int $kind, string $key): ?object;

    public function insertEvent(array $attributes): int;

    public function eventById(int $tenantId, int $journeyId, int $id): ?object;

    public function bind(ShoppingJourney $journey, int $kind, string $hash): void;

    public function coverage(?int $tenantId, ?int $vendorId, CarbonImmutable $asOf): array;

    public function batch(?int $tenantId, ?int $vendorId, string $from, string $to, CarbonImmutable $asOf, int $after, int $limit): array;

    public function cleanup(): void;

    public function vendorApproved(int $tenantId, int $vendorId): bool;

    public function revoke(ShoppingJourney $journey): void;

    public function invalidateContext(ShoppingJourney $journey): void;

    public function advanceSequence(ShoppingJourney $journey, bool $test, bool $limitReached): void;
}
