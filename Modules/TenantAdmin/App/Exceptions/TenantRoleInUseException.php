<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Exceptions;

use RuntimeException;

/**
 * Thrown when a caller attempts to delete a tenant role that still has tenant
 * admins assigned to it (GAP-001). The controller catches this type directly
 * and maps it to a 400 response carrying the assignment count, instead of
 * letting the deletion silently orphan tenant admins (leaving dangling
 * `role_id` values that make `TenantAdmin::hasPermission()` return false for
 * every permission).
 *
 * The message is the localized `tenantadmin::app.tenant.tenant-roles.cannot-delete-in-use`
 * string, with `:count` already interpolated by the Service before construction.
 */
class TenantRoleInUseException extends RuntimeException {}
