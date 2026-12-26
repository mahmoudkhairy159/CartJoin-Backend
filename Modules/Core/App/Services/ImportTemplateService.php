<?php

declare(strict_types=1);

namespace Modules\Core\App\Services;

use Modules\Core\App\Contracts\ImportTemplateServiceInterface;
use Modules\Core\App\Enums\ImportTemplateScope;

final class ImportTemplateService implements ImportTemplateServiceInterface
{
    public function catalogue(ImportTemplateScope $scope): array
    {
        $templates = [];
        foreach ($this->files($scope) as $key => $filename) {
            $templates[] = [
                'key' => $key,
                'name' => str_replace('-', ' ', ucwords($key, '-')),
                'filename' => $filename,
                'download_url' => route($scope->value.'.import-templates.download', ['key' => $key]),
            ];
        }

        return $templates;
    }

    public function path(ImportTemplateScope $scope, string $key): ?string
    {
        $filename = $this->files($scope)[$key] ?? null;

        return $filename === null ? null : public_path('import-templates/'.$filename);
    }

    /** @return array<string, string> Allowlisted paths relative to public/import-templates. */
    private function files(ImportTemplateScope $scope): array
    {
        return match ($scope) {
            ImportTemplateScope::Admin => [
                'users' => 'import-users.xlsx',
                'admins' => 'import-admins.xlsx',
                'tenants' => 'import-tenant.xlsx',
                'tenant-admins' => 'import-tenant-admins.xlsx',
            ],
            ImportTemplateScope::Tenant => [
                'users' => 'tenant/import-users.xlsx',
                'tenant-admins' => 'tenant/import-tenant-admins.xlsx',
            ],
        };
    }
}
