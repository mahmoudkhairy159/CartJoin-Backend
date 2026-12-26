<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Vendor\App\Contracts\VendorFulfillmentInterface;
use Modules\Vendor\App\Contracts\VendorFulfillmentRepositoryInterface;
use Modules\Vendor\App\Models\TenantVendor;

final class VendorFulfillment implements VendorFulfillmentInterface
{
    public function __construct(
        private readonly VendorFulfillmentRepositoryInterface $fulfillment,
        private readonly AuditLogServiceInterface $audit,
    ) {}

    public function linkId(int $tenantId, int $vendorId): int
    {
        return $this->fulfillment->linkId($tenantId, $vendorId);
    }

    public function publicSchedule(int $tenantId, int $vendorId): array
    {
        return $this->fulfillment->publicSchedule($tenantId, $vendorId);
    }

    public function settings(int $tenantId, int $linkId): array
    {
        return $this->settingsFor($this->fulfillment->linkForSettings($tenantId, $linkId));
    }

    public function replace(int $tenantId, int $linkId, array $data): array
    {
        return DB::transaction(function () use ($tenantId, $linkId, $data): array {
            $link = $this->fulfillment->linkForSettings($tenantId, $linkId, forUpdate: true);
            $branches = $data['branches'];
            abort_unless($this->fulfillment->allBranchesActive($tenantId, array_column($branches, 'branch_id')), 404);

            foreach ($data['hours'] ?? [] as $window) {
                if ($window['opens'] === $window['closes']) {
                    throw ValidationException::withMessages(['hours' => __('vendor::fulfillment.invalid-hours')]);
                }
            }

            unset($data['branches']);
            $this->fulfillment->replaceSettings($link, $branches, $data);
            $this->audit->recordTransactional(
                $tenantId, 'tenant_vendor.fulfillment_updated', $link, [], auth('tenant-api')->user(),
            );

            return $this->settingsFor($link);
        }, 3);
    }

    private function settingsFor(TenantVendor $link): array
    {
        return ($link->fulfillment_settings ?? []) + ['branches' => $this->fulfillment->branches($link)];
    }

    public function unavailableReason(int $tenantId, int $vendorId, array $address): ?string
    {
        $settings = $this->publicSchedule($tenantId, $vendorId);
        $areas = $settings['delivery_areas'] ?? [];
        if ($areas !== [] && ! collect($areas)->contains(fn (array $area) =>
            strcasecmp($area['country'], (string) ($address['country'] ?? '')) === 0
            && (empty($area['city']) || mb_strtolower(trim($area['city'])) === mb_strtolower(trim((string) ($address['city'] ?? '')))))) {
            return __('vendor::fulfillment.outside-area');
        }

        $hours = $settings['hours'] ?? null;
        if ($hours === null) {
            return null;
        }
        $now = now($settings['timezone'] ?? 'UTC');
        $day = $now->dayOfWeekIso;
        $previousDay = $day === 1 ? 7 : $day - 1;
        $time = $now->format('H:i');
        $open = collect($hours)->contains(function (array $window) use ($day, $previousDay, $time): bool {
            $overnight = $window['opens'] > $window['closes'];

            return ((int) $window['day'] === $day && $time >= $window['opens'] && ($overnight || $time < $window['closes']))
                || ($overnight && (int) $window['day'] === $previousDay && $time < $window['closes']);
        });

        return $open ? null : __('vendor::fulfillment.closed');
    }

    public function hasBranchRestrictions(int $tenantId, int $vendorId): bool
    {
        return $this->fulfillment->hasBranchRestrictions($tenantId, $vendorId);
    }

    public function scopeLocations(\Illuminate\Database\Eloquent\Builder $locations, int|Builder $vendor, bool $stock = false): \Illuminate\Database\Eloquent\Builder
    {
        return $this->fulfillment->scopeLocations($locations, $vendor, $stock);
    }
}
