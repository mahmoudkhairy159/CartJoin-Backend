<?php

declare(strict_types=1);

/**
 * Legacy fallback lang file.
 *
 * The canonical, single source of truth for shared application messages now
 * lives in Modules/BaseModule/lang/en/app.php and is referenced across the
 * codebase via the `basemodule::app.*` translation namespace.
 *
 * This file is kept only to remain backwards-compatible with any legacy
 * `__('app.*')` calls. It simply re-exports the BaseModule definitions so
 * there is exactly ONE place to maintain shared strings.
 */
return require module_path('BaseModule').'/lang/en/app.php';
