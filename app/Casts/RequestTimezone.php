<?php

declare(strict_types=1);

namespace App\Casts;

use App\Support\RequestDateTimeNormalizer;
use Carbon\Carbon;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Cast for datetime attributes: store UTC in DB, read as Carbon UTC.
 *
 * - set(): Uses {@see RequestDateTimeNormalizer}: ISO-8601 with Z/offset is
 *   parsed as that instant; naive strings use X-Timezone (SetTimezone middleware).
 * - get(): Returns Carbon in UTC. API responses stay UTC; clients convert for display.
 */
class RequestTimezone implements CastsAttributes
{
    /**
     * Cast the DB value (stored UTC) to a Carbon UTC instance.
     * The API always returns UTC; clients handle display conversion themselves.
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        if ($value === null) {
            return null;
        }

        return Carbon::parse($value)->utc();
    }

    /**
     * Store value as UTC
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return RequestDateTimeNormalizer::toUtcDatabaseString(
            RequestDateTimeNormalizer::requestTimezone(),
            $value
        );
    }
}
