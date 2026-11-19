<?php

declare(strict_types=1);

namespace Modules\Reports\App\Exceptions;

/** The bound actor lost identity, permission or workspace approval before execution. */
final class ExportAccessRevokedException extends \RuntimeException {}
