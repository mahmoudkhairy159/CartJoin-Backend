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

        return $repository->filter($this->filters)
            ->select([
                'id',
                'name',
                'username',
                'email',
                'phone',
                'status',
                'blocked',
                'last_login_at',
                'verified_at',
                'tenant_id',
                'created_at',
                'updated_at',
            ])
            ->with('tenant:id,email,phone')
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
        return [
            $user->id,
            $user->name ?? 'N/A',
            $user->username,
            $user->email ?? 'N/A',
            $user->phone ?? 'N/A',
            $user->is_active ? 'Active' : 'Inactive',
            $user->blocked ? 'Yes' : 'No',
            $user->last_login_at ? $this->formatDateTime($user->last_login_at) : 'Never',
            $user->verified_at ? $this->formatDateTime($user->verified_at) : 'Not Verified',
            $user->tenant->name ?? 'N/A',
            $user->tenant->email ?? 'N/A',
            $user->tenant->phone ?? 'N/A',
            $this->formatDateTime($user->created_at),
            $this->formatDateTime($user->updated_at),
        ];
    }
}
