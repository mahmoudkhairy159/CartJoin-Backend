<?php

declare(strict_types=1);

namespace Modules\Admin\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Modules\Admin\App\Repositories\AdminRepository;
use Modules\BaseModule\App\Exports\BaseExportFile;

class AdminsExport extends BaseExportFile
{
    /**
     * Query for the export.
     */
    public function query(): Builder
    {
        $repository = app(AdminRepository::class);

        return $repository->filter($this->filters)
            ->with([
                'role',
            ])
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
            'Birth Date',
            'Role',
            'Is Active',
            'Blocked',
            'Created At',
        ];
    }

    /**
     * Map data for each row.
     */
    public function map($admin): array
    {
        return [
            $admin->id,
            $admin->name,
            $admin->username,
            $admin->email,
            $admin->phone ?? 'N/A',
            $this->formatDate($admin->birth_date),
            $admin->role?->name ?? 'N/A',
            $admin->is_active ? 'Active' : 'Inactive',
            $admin->blocked ? 'Yes' : 'No',
            $this->formatDateTime($admin->created_at),
        ];
    }
}
