---
description: Run migrations in the correct order (modules first, then base)
---

Run the following commands in order and report any errors:

1. `php artisan module:migrate-ordered`
2. `php artisan migrate`
3. `php artisan optimize:clear`

If any migration fails, analyze the error and suggest a fix.

$ARGUMENTS
