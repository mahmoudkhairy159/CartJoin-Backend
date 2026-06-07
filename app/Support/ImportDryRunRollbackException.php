<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/**
 * Thrown after a dry-run import row updates stats so the surrounding DB transaction rolls back.
 */
/**
 * Used only where an import still rolls back a transaction after dry-run stats (e.g. nested brand/model/type writes).
 * Prefer the Driver module isDryRun() + read-only preview pattern for new imports.
 */
final class ImportDryRunRollbackException extends RuntimeException {}
