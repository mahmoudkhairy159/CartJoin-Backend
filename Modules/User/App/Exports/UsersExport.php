<?php

declare(strict_types=1);

namespace Modules\User\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Exports\BaseExportFile;
use Modules\User\App\Repositories\UserRepository;

class UsersExport extends BaseExportFile
{
    /**
     * Query for the export.
     */
    public function query(): Builder
    {
        $repository = app(UserRepository::class);

        return $repository->getAll($this->filters)
            ->select([
                'id',
                'name',
                'username',
                'email',
                'phone',
                'is_active',
                'blocked',
                'last_login_at',
                'verified_at',
                'tenant_id',
                'created_at',
                'updated_at',
            ])
            ->when(! isset($this->filters['customerTenantId']), fn ($q) => $q->with('tenant:id,email,phone'))
            ->orderBy('id', 'desc');
    }

    /**
     * Define headings for the export.
     */
    public function headings(): array
    {
        return [
            'ID',
            'Name',
            'Username',
            'Email',
            'Phone',
            'Status',
            'Blocked',
            'Last Login',
            'Verified At',
            'Tenant Name',
            'Tenant Email',
            'Tenant Phone',
            'Created At',
            'Updated At',
        ];
    }

    /**
     * Map data for each row.
     */
    public function map($user): array
    {
        $tenantId = $this->filters['customerTenantId'] ?? null;
        $local = $tenantId ? $user->tenantCustomers()->where('tenant_id', $tenantId)->first() : null;

        return [
            $user->id,
            $user->name ?? 'N/A',
            $user->username,
            $user->email ?? 'N/A',
            $user->phone ?? 'N/A',
            ($local?->is_active ?? $user->is_active) ? 'Active' : 'Inactive',
            ($local?->blocked ?? $user->blocked) ? 'Yes' : 'No',
            $tenantId ? 'N/A' : ($user->last_login_at ? $this->formatDateTime($user->last_login_at) : 'Never'),
            $user->verified_at ? $this->formatDateTime($user->verified_at) : 'Not Verified',
            $tenantId ? 'N/A' : ($user->tenant?->name ?? 'N/A'),
            $tenantId ? 'N/A' : ($user->tenant?->email ?? 'N/A'),
            $tenantId ? 'N/A' : ($user->tenant?->phone ?? 'N/A'),
            $this->formatDateTime($local?->created_at ?? $user->created_at),
            $this->formatDateTime($local?->updated_at ?? $user->updated_at),
        ];
    }
}
