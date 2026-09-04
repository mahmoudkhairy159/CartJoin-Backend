<?php

declare(strict_types=1);

namespace Modules\Core\Database\Seeders\Concerns;

use Carbon\Carbon;

/**
 * Ensures seeders store all datetime values in UTC.
 *
 * Contract: The application stores datetimes in the database in UTC and
 * converts to the requester's timezone (e.g. X-Timezone header) for display.
 * Seeders must therefore write UTC timestamps so that exports and API
 * responses show correct local times.
 *
 * Usage: use this trait in any seeder that sets created_at, updated_at,
 * or other datetime columns, and call seedNow() instead of now() when
 * you need an explicit UTC timestamp.
 */
trait SeedsWithUtcTimestamps
{
    /**
     * Current moment in UTC. Use when seeding datetime columns so stored
     * values are always UTC regardless of app or server timezone.
     */
    protected function seedNow(): Carbon
    {
        return Carbon::now('UTC');
    }

    /**
     * Today's date at midnight UTC. Use for date-only semantics in UTC.
     */
    protected function seedToday(): Carbon
    {
        return Carbon::today('UTC');
    }
}
