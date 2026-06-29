<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Exceptions;

use RuntimeException;

/**
 * Thrown when a tenant-vendor status transition is not permitted by the
 * TenantVendorStatus state machine (e.g. re-approving an already-approved
 * association, or rejecting a suspended one).
 *
 * The service throws this and the controllers map it to a 422 response.
 */
class InvalidTenantVendorTransitionException extends RuntimeException {}
