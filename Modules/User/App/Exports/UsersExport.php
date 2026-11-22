<?php

declare(strict_types=1);

namespace Modules\User\App\Exports;

use App\Scopes\ActiveScope;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Modules\BaseModule\App\Exports\BaseExportFile;
use Modules\User\App\Repositories\UserRepository;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class UsersExport extends BaseExportFile implements WithCustomValueBinder
{
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return (new DefaultValueBinder)->bindValue($cell, $value);
    }

    /**
     * Query for the export.
     */
    public function query(): Builder
    {
        $repository = app(UserRepository::class);

        return $repository->getAll($this->filters)
            ->withoutGlobalScope(ActiveScope::class)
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
            ->when(isset($this->filters['customerTenantId']), fn ($q) => $q->with([
                'tenantCustomers' => fn ($customers) => $customers->where('tenant_customers.tenant_id', $this->filters['customerTenantId']),
            ]))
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
        $local = $tenantId ? $user->tenantCustomers->first() : null;

        return [
            $user->id,
            $user->name ?? 'N/A',
            $user->username,
            $user->email ?? 'N/A',
            $user->phone ?? 'N/A',
            ($tenantId ? $local?->is_active : $user->is_active) ? 'Active' : 'Inactive',
            ($tenantId ? $local?->blocked : $user->blocked) ? 'Yes' : 'No',
            $tenantId ? 'N/A' : ($user->last_login_at ? $this->formatDateTime($user->last_login_at) : 'Never'),
            $user->verified_at ? $this->formatDateTime($user->verified_at) : 'Not Verified',
            $tenantId ? 'N/A' : ($user->tenant?->name ?? 'N/A'),
            $tenantId ? 'N/A' : ($user->tenant?->email ?? 'N/A'),
            $tenantId ? 'N/A' : ($user->tenant?->phone ?? 'N/A'),
            $this->formatDateTime($tenantId ? $local?->created_at : $user->created_at),
            $this->formatDateTime($tenantId ? $local?->updated_at : $user->updated_at),
        ];
    }
}
