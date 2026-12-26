<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Controllers\Tenant;

use Modules\Core\App\Contracts\ImportTemplateServiceInterface;
use Modules\Core\App\Enums\ImportTemplateScope;
use Modules\Core\App\Http\Controllers\ImportTemplateController as BaseImportTemplateController;

final class ImportTemplateController extends BaseImportTemplateController
{
    public function __construct(ImportTemplateServiceInterface $templates)
    {
        parent::__construct($templates, ImportTemplateScope::Tenant);
        $this->middleware('tenantPermission:import-templates.show');
    }
}
