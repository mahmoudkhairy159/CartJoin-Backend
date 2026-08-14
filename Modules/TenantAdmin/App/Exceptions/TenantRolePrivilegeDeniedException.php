<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Exceptions;

use RuntimeException;

/**
 * Thrown when a tenant admin attempts to create/update a tenant role with a
 * permission grant beyond their own ceiling (GAP-001, mirroring SEC-002's
 * `AdminPrivilegeDeniedException`). Business rule:
 * "Tenant Admin cannot grant permissions they do not hold"
 * (documentation/business-requirements/tenant-admin.md). The controller
 * catches this type and maps it to a 403 response.
 */
final class TenantRolePrivilegeDeniedException extends RuntimeException {}
