<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\User\App\Models\UserExportJob;

interface CustomerDataExportRepositoryInterface
{
    public function forCustomer(int $userId): Builder;

    public function persistRequest(UserExportJob $job): void;

    public function staffJob(string $publicId, string $guard, ?int $requesterId, ?int $tenantId): ?UserExportJob;
}
