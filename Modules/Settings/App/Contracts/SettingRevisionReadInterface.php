<?php

declare(strict_types=1);

namespace Modules\Settings\App\Contracts;

use Illuminate\Http\JsonResponse;

interface SettingRevisionReadInterface
{
    public function read(string $group, ?int $tenantId, callable $response): JsonResponse;

    public function current(string $group, ?int $tenantId): int;

    public function history(string $group, ?int $tenantId, bool $tenantStaff = false): array;

    public function previousValues(string $group, ?int $tenantId, int $id, bool $tenantStaff): array;
}
