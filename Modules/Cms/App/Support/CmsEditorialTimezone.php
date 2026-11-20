<?php

declare(strict_types=1);

namespace Modules\Cms\App\Support;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Carbon;
use Modules\Tenant\App\Models\TenantSetting;

final class CmsEditorialTimezone
{
    public function name(int $tenantId): string
    {
        $attributes = request()->attributes;
        $key = 'cms.editor_timezone.'.$tenantId;
        if ($attributes->has($key)) {
            return $attributes->getString($key);
        }

        $candidate = TenantSetting::query()->where('tenant_id', $tenantId)->value('timezone');
        $name = is_string($candidate) && in_array($candidate, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)
            ? $candidate : 'UTC';
        $attributes->set($key, $name);

        return $name;
    }

    public function instant(int $tenantId, string $local): ?Carbon
    {
        $format = 'Y-m-d\TH:i';
        $zone = new DateTimeZone($this->name($tenantId));
        $wallClock = DateTimeImmutable::createFromFormat('!'.$format, $local, new DateTimeZone('UTC'));
        if ($wallClock === false || $wallClock->format($format) !== $local) {
            return null;
        }

        $nominal = $wallClock->getTimestamp();
        $transitions = $zone->getTransitions($nominal - 172800, $nominal + 172800);
        $offsets = $transitions === false ? [$zone->getOffset($wallClock)] : array_unique(array_column($transitions, 'offset'));
        $matches = [];
        foreach ($offsets as $offset) {
            $candidate = Carbon::createFromTimestampUTC($nominal - $offset);
            if ($candidate->copy()->setTimezone($zone)->format($format) === $local) {
                $matches[] = $candidate;
            }
        }

        return count($matches) === 1 ? $matches[0] : null;
    }
}
