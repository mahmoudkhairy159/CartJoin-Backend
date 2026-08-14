<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Exceptions;

use RuntimeException;

/**
 * A vendor-portal actor attempted a staff/role mutation beyond their grant
 * ceiling, or a protected owner/self mutation (SEC-001). Controllers map
 * this to HTTP 403.
 */
final class VendorAdminPrivilegeDeniedException extends RuntimeException {}
