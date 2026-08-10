<?php

declare(strict_types=1);

namespace App\Contracts\Tenancy;

use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Modules\Tenant\App\Models\Tenant;

interface TenantContextInterface
{
    public function id(): ?int;

    public function tenant(): ?Tenant;

    public function check(): bool;

    public function surface(): ?Surface;

    public function initialize(Tenant $tenant, Surface $surface, Origin $origin): void;

    public function observe(Tenant $tenant, Surface $surface, Origin $origin): void;

    public function end(): void;

    public function run(Tenant $tenant, Surface $surface, Origin $origin, callable $callback): mixed;

    public function central(callable $callback): mixed;

    public function resolve(int $tenantId, Surface $surface, ?string $routeName = null): Tenant;
}
