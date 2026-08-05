<?php

declare(strict_types=1);

namespace Modules\Commission\App\Exceptions;

use RuntimeException;

/**
 * Base class for commission domain exceptions so callers may catch the
 * family with a single type, while the dispatcher still gets the precise
 * subclass for logging and HTTP mapping.
 */
class CommissionConfigurationException extends RuntimeException {}
