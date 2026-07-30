<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Settings — User API (user-api guard)
|--------------------------------------------------------------------------
|
| Intentionally empty. The scaffold shipped an `apiResource('settings')` here
| pointing at a stub controller that returned Blade views under the CUSTOMER
| guard — the wrong actor for a resource that is Admin/Tenant-managed
| (spec 032, T002). Customers read public configuration through Core's
| user-surface CoreConfig endpoints, not through this module.
*/
