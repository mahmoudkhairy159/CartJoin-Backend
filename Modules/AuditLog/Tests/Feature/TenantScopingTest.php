<?php

declare(strict_types=1);

namespace Modules\AuditLog\Tests\Feature;

use Modules\AuditLog\App\Repositories\AuditLogRepository;
use Tests\TestCase;

final class TenantScopingTest extends TestCase
{
    public function test_tenant_query_builder_contains_the_authenticated_tenant_predicate(): void
    {
        $repository = app(AuditLogRepository::class);
        $sql = $repository->getAllForTenant(42, ['tenant_id' => 999])->toSql();

        self::assertStringContainsString('tenant_id', $sql);
        self::assertSame([42], $repository->getAllForTenant(42, ['tenant_id' => 999])->getBindings());
    }
}
