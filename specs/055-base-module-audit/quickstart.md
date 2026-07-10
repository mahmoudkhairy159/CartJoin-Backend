# Quickstart: Verifying the BaseModule Audit Fix

## REQ-055-001 — Failure is now logged

```bash
php artisan tinker
>>> // Trigger a duplicate-key failure through any module using the default CustomBaseRepository::createOne()
>>> $service = app(\Modules\Tax\App\Contracts\TaxServiceInterface::class);
>>> $service->createOne(['tenant_id' => 1, 'code' => 'VAT', 'rate' => 15, 'name' => ['en' => 'VAT']]); // first insert
>>> $service->createOne(['tenant_id' => 1, 'code' => 'VAT', 'rate' => 20, 'name' => ['en' => 'VAT 2']]); // duplicate — expect thrown "create-failed" exception, same as before
```

```bash
tail -n 20 storage/logs/laravel.log
# Expect: a log entry containing the real underlying exception (e.g. a
# unique-constraint QueryException), not just silence.
```

## REQ-055-002 — No behavior change

```bash
php artisan test Modules/Tax/tests/Feature/
php artisan test Modules/BaseModule/tests/Feature/
# Confirm every existing module's create/update/delete tests still pass
# unchanged — same return values, same thrown exception types/messages.
```
