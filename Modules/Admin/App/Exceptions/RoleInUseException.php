<?php

declare(strict_types=1);

namespace Modules\Admin\App\Exceptions;

use RuntimeException;

/**
 * Thrown when a caller attempts to delete a role that still has administrators
 * assigned to it (DATA-001). The controller catches this type directly and maps
 * it to a 400 response carrying the assignment count, instead of letting the
 * deletion silently orphan admins (leaving dangling `role_id` values that make
 * `Admin::hasPermission()` return false for every permission).
 *
 * The message is the localized `admin::app.roles.cannot-delete-in-use` string,
 * with `:count` already interpolated by the Service before construction.
 */
class RoleInUseException extends RuntimeException {}
