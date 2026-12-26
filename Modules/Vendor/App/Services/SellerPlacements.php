<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Vendor\App\Contracts\SellerPlacementRepositoryInterface;
use Modules\Vendor\App\Contracts\SellerPlacementsInterface;

final class SellerPlacements implements SellerPlacementsInterface
{
    public function __construct(private readonly SellerPlacementRepositoryInterface $placements) {}

    public function list(int $tenantId, int $linkId): array
    {
        $vendorId = $this->placements->vendorForLink($tenantId, $linkId);
        $page = $this->placements->pageForSeller($tenantId, $vendorId);

        return ['records' => $page->items(), 'last_page' => $page->lastPage()];
    }

    public function create(int $tenantId, int $linkId, int $actorId, array $data): int
    {
        $start = CarbonImmutable::parse($data['starts_at'])->utc();
        $end = CarbonImmutable::parse($data['ends_at'])->utc();
        if ($end->gt($start->addDays(30))) {
            throw ValidationException::withMessages(['ends_at' => __('vendor::placement.duration')]);
        }

        return DB::transaction(function () use ($tenantId, $linkId, $actorId, $data, $start, $end): int {
            $vendorId = $this->placements->vendorForLink($tenantId, $linkId, lockTenant: true);
            $startsAt = $start->toDateTimeString();
            $endsAt = $end->toDateTimeString();
            if ($this->placements->overlaps($tenantId, $startsAt, $endsAt)) {
                throw ValidationException::withMessages(['starts_at' => __('vendor::placement.conflict')]);
            }
            $productId = $this->placements->publishedProductId($tenantId, $vendorId, (int) $data['product_id']);
            $currencyId = $this->placements->storeCurrencyId($tenantId);
            if (! $currencyId) {
                throw ValidationException::withMessages(['amount' => __('vendor::placement.currency')]);
            }

            return $this->placements->book(
                $tenantId, $vendorId, $productId, $currencyId, $actorId, (string) $data['amount'], $startsAt, $endsAt,
            );
        }, 3);
    }

    public function verify(int $tenantId, int $linkId, int $id, int $actorId, string $reference): void
    {
        DB::transaction(function () use ($tenantId, $linkId, $id, $actorId, $reference): void {
            $vendorId = $this->placements->vendorForLink($tenantId, $linkId, lockTenant: true);
            $row = $this->placements->lockPlacement($tenantId, $vendorId, $id);
            if ($row->verified_at !== null || $row->cancelled_at !== null || (int) $row->created_by === $actorId
                || CarbonImmutable::parse($row->ends_at, 'UTC')->isPast()) {
                throw ValidationException::withMessages(['payment_reference' => __('vendor::placement.review')]);
            }
            $reference = strtoupper(trim($reference));
            if ($this->placements->paymentReferenceExists($tenantId, $reference)
                || $this->placements->overlaps($tenantId, $row->starts_at, $row->ends_at, verifiedOnly: true)) {
                throw ValidationException::withMessages(['payment_reference' => __('vendor::placement.conflict')]);
            }
            $this->placements->markVerified($tenantId, $vendorId, $id, $actorId, $reference);
        }, 3);
    }

    public function cancel(int $tenantId, int $linkId, int $id): void
    {
        DB::transaction(function () use ($tenantId, $linkId, $id): void {
            $vendorId = $this->placements->vendorForLink($tenantId, $linkId, lockTenant: true);
            $this->placements->markCancelled($tenantId, $vendorId, $id, auth('tenant-api')->id());
        }, 3);
    }

    public function visible(int $tenantId): Collection
    {
        return $this->placements->visibleProducts($tenantId, now('UTC')->toDateTimeString());
    }
}
