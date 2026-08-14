<?php

declare(strict_types=1);

namespace Modules\Admin\App\Exceptions;

use RuntimeException;

/**
 * Actor attempted a privileged-identity mutation beyond their grant ceiling
 * (SEC-002 / SEC-003). Controllers map this to HTTP 403.
 */
final class AdminPrivilegeDeniedException extends RuntimeException {}
