<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/**
 * Used only where an import still rolls back a transaction after dry-run stats (e.g. nested brand/model/type writes).
 * Prefer read-only preview import classes for new imports.
 */
final class ImportDryRunRollbackException extends RuntimeException {}
