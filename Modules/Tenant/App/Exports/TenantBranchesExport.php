<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Exports\BaseExportFile;
use Modules\Tenant\App\Repositories\TenantBranchRepository;

class TenantBranchesExport extends BaseExportFile
{
    /**
     * Query for the export.
     */
    public function query(): Builder
    {
        $repository = app(TenantBranchRepository::class);

        // `address.translations` is eager-loaded so the per-locale columns
        // below do not issue one query per exported row.
        return $repository->getAll($this->filters, ['tenant', 'address', 'address.translations'])
            ->orderBy('id', 'desc');
    }

    /**
     * Define headings for the export.
     *
     * The address columns are emitted once per locale (`address_en`, …) using
     * exactly the header names the importer reads back, so an exported
     * workbook re-imports without editing.
     */
    public function headings(): array
    {
        $headings = [
            'ID',
            'Tenant ID',
            'Tenant Name',
            'Tenant Email',
            'Tenant Phone',
            'Branch Name',
            'Branch Slug',
        ];

        foreach ($this->locales() as $locale) {
            $headings[] = 'address_'.$locale;
        }

        return array_merge($headings, [
            'Branch Latitude',
            'Branch Longitude',
            'Address Type',
            'Address Phone',
            'City ID',
            'State ID',
            'Country ID',
            'Postal Code',
            'Branch Phone',
            'Branch Email',
            'Created At',
            'Updated At',
        ]);
    }

    /**
     * Map data for each row.
     */
    public function map($tenantBranch): array
    {
        $address = $tenantBranch->address;
        $translations = $address?->getTranslationsArray() ?? [];

        $row = [
            $tenantBranch->id,
            $tenantBranch->tenant_id,
            $tenantBranch->name,
            $tenantBranch->tenant?->email ?? 'N/A',
            $tenantBranch->tenant?->phone ?? 'N/A',
            $tenantBranch->name,
            $tenantBranch->slug,
        ];

        foreach ($this->locales() as $locale) {
            $row[] = $translations[$locale]['address'] ?? 'N/A';
        }

        return array_merge($row, [
            $address?->latitude ?? 'N/A',
            $address?->longitude ?? 'N/A',
            $address?->type?->value ?? 'N/A',
            $address?->phone ?? 'N/A',
            $address?->city_id ?? 'N/A',
            $address?->state_id ?? 'N/A',
            $address?->country_id ?? 'N/A',
            $address?->postal_code ?? 'N/A',
            $tenantBranch->phone ?? 'N/A',
            $tenantBranch->email ?? 'N/A',
            $this->formatDateTime($tenantBranch->created_at),
            $this->formatDateTime($tenantBranch->updated_at),
        ]);
    }

    /**
     * @return list<string>
     */
    private function locales(): array
    {
        return array_values(core()->getSupportedLanguagesKeys());
    }
}
