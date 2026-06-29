<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Exceptions;

use RuntimeException;

/**
 * Thrown when a (vendor_id, tenant_id) payout-account pair already exists.
 *
 * The FormRequest enforces the composite unique rule for the happy path, but a
 * concurrent request can still win the race between validation and INSERT.
 * The service catches that QueryException and rethrows this domain exception so
 * the controller can map it to a clean 422 instead of a 500.
 */
class DuplicatePayoutAccountException extends RuntimeException {}
