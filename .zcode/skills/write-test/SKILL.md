---
name: write-test
description: "Use this skill when writing PHPUnit feature tests for API endpoints in this project. Trigger when asked to: write tests, add tests, create test coverage, or test an endpoint. Covers authentication (401), authorization (403), validation (422), success (200/201), and edge cases (404, restore, soft-deletion)."
---

# PHPUnit Feature Test Writing

You are writing PHPUnit feature tests for this Laravel 12 Modular Monolith API.

## Test Location

```
tests/Feature/{Module}/{Model}Test.php
```

## Test Class Structure

```php
<?php

namespace Tests\Feature\{Module};

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\{Module}\App\Models\{Model};
use Tests\TestCase;

class {Model}Test extends TestCase
{
    use RefreshDatabase;

    private string $baseUrl = '/api/{guard}/v1/{resource}';

    // Helpers
    private function actingAsAdmin(): self { ... }
    private function create{Model}(array $overrides = []): {Model} { ... }
}
```

## Required Test Coverage

### 1. Authentication (401)

```php
public function test_unauthenticated_request_returns_401(): void
{
    $response = $this->getJson($this->baseUrl);
    $response->assertStatus(401);
}
```

### 2. Authorization (403)

```php
public function test_unauthorized_user_returns_403(): void
{
    $this->actingAsGuard($this->guard); // no permission
    $response = $this->postJson($this->baseUrl, $this->validPayload());
    $response->assertStatus(403);
}
```

### 3. Validation (422)

```php
public function test_missing_required_field_returns_422(): void
{
    $this->actingAsAdmin();
    $response = $this->postJson($this->baseUrl, []);
    $response->assertStatus(422)
             ->assertJsonValidationErrors(['field_name']);
}
```

### 4. Success — index (200)

```php
public function test_index_returns_paginated_list(): void
{
    $this->actingAsAdmin();
    {Model}::factory()->count(3)->create();

    $response = $this->getJson($this->baseUrl);
    $response->assertStatus(200)
             ->assertJsonStructure(['data' => [['id']]]);
}
```

### 5. Success — store (201)

```php
public function test_store_creates_resource(): void
{
    $this->actingAsAdmin();
    $response = $this->postJson($this->baseUrl, $this->validPayload());
    $response->assertStatus(201);
    $this->assertDatabaseHas('{models}', ['field' => 'value']);
}
```

### 6. Success — show (200)

```php
public function test_show_returns_resource(): void
{
    $this->actingAsAdmin();
    $model = $this->create{Model}();
    $response = $this->getJson("{$this->baseUrl}/{$model->id}");
    $response->assertStatus(200)->assertJsonFragment(['id' => $model->id]);
}
```

### 7. Not Found (404)

```php
public function test_show_returns_404_for_nonexistent_resource(): void
{
    $this->actingAsAdmin();
    $response = $this->getJson("{$this->baseUrl}/99999");
    $response->assertStatus(404);
}
```

### 8. Success — update (200)

```php
public function test_update_modifies_resource(): void
{
    $this->actingAsAdmin();
    $model = $this->create{Model}();
    $response = $this->putJson("{$this->baseUrl}/{$model->id}", $this->updatePayload());
    $response->assertStatus(200);
    $this->assertDatabaseHas('{models}', ['field' => 'updated_value']);
}
```

### 9. Success — destroy (200)

```php
public function test_destroy_deletes_resource(): void
{
    $this->actingAsAdmin();
    $model = $this->create{Model}();
    $response = $this->deleteJson("{$this->baseUrl}/{$model->id}");
    $response->assertStatus(200);
    $this->assertDatabaseMissing('{models}', ['id' => $model->id]);
}
```

### 10. Restore Account (if applicable)

```php
public function test_restore_account_clears_deleted_by_user_at(): void
{
    $this->actingAsAdmin();
    $model = $this->create{Model}(['deleted_by_user_at' => now()]);
    $response = $this->postJson("{$this->baseUrl}/{$model->id}/restore-account");
    $response->assertStatus(200);
    $this->assertDatabaseHas('{models}', ['id' => $model->id, 'deleted_by_user_at' => null]);
}
```

## JWT Auth Helpers

```php
// Admin guard
private function actingAsAdmin(): static
{
    $admin = \Modules\Admin\App\Models\Admin::factory()->create();
    $token = auth('admin-api')->login($admin);
    $this->withHeader('Authorization', "Bearer {$token}");
    return $this;
}

// Tenant guard
private function actingAsTenant(): static
{
    $tenant = \Modules\Tenant\App\Models\TenantAdmin::factory()->create();
    $token = auth('tenant-api')->login($tenant);
    $this->withHeader('Authorization', "Bearer {$token}");
    return $this;
}
```

## Running Tests

```bash

# Run a single test file

php artisan test --compact tests/Feature/{Module}/{Model}Test.php

# Run a specific test method

php artisan test --compact --filter=test_store_creates_resource

# Run all tests

php artisan test --compact
```

## Notes

- Use `RefreshDatabase` on every test class
- Use factories to create models, not `Model::create()` directly
- Check if a factory has custom states before manually setting attributes
- Assert database state with `assertDatabaseHas` / `assertDatabaseMissing`
- Test both happy paths AND failure paths for every endpoint
- After all tests pass, run `vendor/bin/pint --dirty` to format