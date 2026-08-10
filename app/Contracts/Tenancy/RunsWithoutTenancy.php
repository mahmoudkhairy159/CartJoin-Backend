<?php

declare(strict_types=1);

namespace App\Contracts\Tenancy;

/** Marker for deliberately platform-wide queued and scheduled work. */
interface RunsWithoutTenancy {}
