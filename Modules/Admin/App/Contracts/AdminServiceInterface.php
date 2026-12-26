<?php

declare(strict_types=1);

namespace Modules\Admin\App\Contracts;

use Modules\Admin\App\Enums\AdminExportJobType;
use Modules\Admin\App\Models\Admin;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface AdminServiceInterface extends BaseServiceInterface
{
    public function findByEmail(string $email): ?Admin;

    public function block(int $adminId): bool;

    /**
     * Idempotent deactivation: always targets is_active = 0.
     *
     * @return array{changed: bool, admin: Admin}
     */
    public function deactivateAdmin(int $adminId): array;

    /**
     * Idempotent reactivation: always targets is_active = 1.
     *
     * @return array{changed: bool, admin: Admin}
     */
    public function reactivateAdmin(int $adminId): array;

    /**
     * Non-idempotent toggle (1 ⇄ 0). Distinct from deactivate/reactivate.
     *
     * @return array{is_active: int, admin: Admin}
     */
    public function toggleIsActive(int $adminId): array;

    // Export / import-preview job polling (PERF-001)
    public function showExportJob(string $publicId, ?int $requesterId, AdminExportJobType $expectedType = AdminExportJobType::EXPORT): array;

    public function downloadExportJob(string $publicId, ?int $requesterId): array;
}
