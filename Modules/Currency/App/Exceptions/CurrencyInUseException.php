<?php

declare(strict_types=1);

namespace Modules\Currency\App\Exceptions;

use RuntimeException;

/**
 * Thrown when a platform admin attempts to delete a currency row that is still
 * referenced by a restrictOnDelete FK (tenant_settings, countries, orders, …).
 */
class CurrencyInUseException extends RuntimeException {}
