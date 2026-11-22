<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Services;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\PriceList\App\Enums\PriceListAudience;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Models\PriceListVersion;

final class PriceListPolicy
{
    /** @var array<int, DateTimeZone> */
    private array $timezones = [];

    /** Run inside the header write transaction so group deletion shares this lock. */
    public function normalizeHeader(array $data, int $tenantId, PriceList|PriceListVersion|null $existing = null): array
    {
        $validFrom = array_key_exists('valid_from', $data) ? $data['valid_from'] : $existing?->valid_from?->format('Y-m-d');
        $validTo = array_key_exists('valid_to', $data) ? $data['valid_to'] : $existing?->valid_to?->format('Y-m-d');

        if ($validFrom !== null && $validTo !== null && $validTo < $validFrom) {
            throw ValidationException::withMessages(['valid_to' => __('pricelist::app.price-lists.invalid-window')]);
        }

        $changesAudience = array_key_exists('audience_type', $data);
        $changesGroup = array_key_exists('user_group_id', $data);
        $groupId = $changesGroup ? $data['user_group_id'] : $existing?->user_group_id;
        $audience = $existing?->audience_type;

        if ($changesAudience) {
            $requestedAudience = $data['audience_type'];
            $audience = $requestedAudience instanceof PriceListAudience
                ? $requestedAudience
                : $this->parseAudience($requestedAudience);
        } elseif ($changesGroup && $groupId !== null) {
            // Legacy clients can still explicitly target an existing group.
            $audience = PriceListAudience::CUSTOMER_GROUP;
        }

        if ($audience === PriceListAudience::TENANT_WIDE) {
            if ($changesGroup && $groupId !== null) {
                throw ValidationException::withMessages(['user_group_id' => __('pricelist::app.price-lists.public-audience-group')]);
            }

            $groupId = null;
        } elseif ($audience === PriceListAudience::CUSTOMER_GROUP) {
            if ($groupId === null || ! DB::table('user_groups')->where('tenant_id', $tenantId)
                ->where('id', $groupId)
                ->when($existing === null || $changesGroup || $changesAudience || ($data['is_active'] ?? false),
                    fn ($group) => $group->whereNull('archived_at'))
                ->lockForUpdate()->first(['id'])) {
                throw ValidationException::withMessages(['user_group_id' => __('pricelist::app.price-lists.invalid-group')]);
            }
        } elseif ($existing === null || $changesAudience || $changesGroup || ($data['is_active'] ?? false)) {
            throw ValidationException::withMessages(['audience_type' => __('pricelist::app.price-lists.audience-required')]);
        }

        if ($changesAudience || $changesGroup) {
            $data['audience_type'] = $audience;
            $data['user_group_id'] = $groupId;
        }

        return $data;
    }

    public function effectiveState(PriceList|PriceListVersion $list, ?DateTimeInterface $evaluatedAt = null): string
    {
        $tenantId = (int) $list->tenant_id;
        $groupId = $list->user_group_id;
        $validAudience = match ($list->audience_type) {
            PriceListAudience::TENANT_WIDE => $groupId === null,
            PriceListAudience::CUSTOMER_GROUP => $groupId !== null && $this->groupMatchesTenant($list, $tenantId),
            null => false,
        };

        if (! $validAudience) {
            return 'review_required';
        }

        if (! $list->is_active) {
            return 'disabled';
        }

        if ($list->relationLoaded('tenantSettings')) {
            $this->timezones[$tenantId] ??= $this->parseTimezone($list->tenantSettings?->timezone);
        }

        $today = $this->localDate($tenantId, $evaluatedAt ?? now());

        return match (true) {
            $list->valid_from !== null && $today < $list->valid_from->format('Y-m-d') => 'scheduled',
            $list->valid_to !== null && $today > $list->valid_to->format('Y-m-d') => 'expired',
            default => 'live',
        };
    }

    public function localDate(int $tenantId, DateTimeInterface $evaluatedAt): string
    {
        $timezone = $this->timezones[$tenantId] ??= $this->tenantTimezone($tenantId);

        return DateTimeImmutable::createFromInterface($evaluatedAt)->setTimezone($timezone)->format('Y-m-d');
    }

    public function timezoneName(int $tenantId): string
    {
        return ($this->timezones[$tenantId] ??= $this->tenantTimezone($tenantId))->getName();
    }

    public function isPrioritySelectionEnabled(int $tenantId): bool
    {
        return $this->tenantConfigured('priority_tenants', $tenantId);
    }

    public function shouldCompareSelection(int $tenantId): bool
    {
        return $this->tenantConfigured('comparison_tenants', $tenantId);
    }

    public function usesLegacyGroupSelection(int $tenantId): bool
    {
        return $this->tenantConfigured('legacy_group_selection_tenants', $tenantId);
    }

    private function tenantTimezone(int $tenantId): DateTimeZone
    {
        return $this->parseTimezone(DB::table('tenant_settings')->where('tenant_id', $tenantId)->value('timezone'));
    }

    private function parseTimezone(?string $timezone): DateTimeZone
    {
        try {
            return new DateTimeZone($timezone ?: 'UTC');
        } catch (Exception) {
            return new DateTimeZone('UTC');
        }
    }

    private function groupMatchesTenant(PriceList|PriceListVersion $list, int $tenantId): bool
    {
        if ($list->relationLoaded('userGroup') && $list->userGroup?->tenant_id !== null) {
            return (int) $list->userGroup->tenant_id === $tenantId;
        }

        return DB::table('user_groups')->where('tenant_id', $tenantId)->where('id', $list->user_group_id)
            ->whereNull('archived_at')->exists();
    }

    private function parseAudience(mixed $audience): ?PriceListAudience
    {
        if ((! is_int($audience) && ! is_string($audience)) || ! PriceListAudience::isValidValue($audience)) {
            return null;
        }

        return PriceListAudience::from((int) $audience);
    }

    private function tenantConfigured(string $setting, int $tenantId): bool
    {
        $tenants = array_map('trim', explode(',', (string) config('pricelist.'.$setting, '')));

        return in_array('*', $tenants, true) || in_array((string) $tenantId, $tenants, true);
    }
}
