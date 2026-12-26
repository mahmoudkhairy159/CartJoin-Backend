<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Requests\User\OrderReturn;

use Modules\OrderReturn\App\Http\Requests\ReturnFiltersRequest;

/** Store and shopper identity come from the authenticated request context. */
final class ListMyReturnsRequest extends ReturnFiltersRequest {}
