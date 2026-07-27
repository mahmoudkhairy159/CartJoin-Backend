<?php

declare(strict_types=1);

namespace Modules\Admin\App\Exceptions;

use RuntimeException;

/**
 * Thrown when a caller attempts to delete the super-admin role
 * (Role::SUPER_ADMIN_ID). The controller catches this type directly and maps
 * it to a 400 response, instead of relying on a generic Exception's numeric
 * code to signal the rejection.
 */
class CannotDeleteSuperAdminRoleException extends RuntimeException {}
