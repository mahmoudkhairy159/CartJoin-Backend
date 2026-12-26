<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Requests\Admin;

use Modules\BaseModule\App\Http\Requests\ExportFilterRequest;

final class ExportCitiesRequest extends ExportFilterRequest
{
    protected const IDS = ['countryId', 'stateId'];
    protected const FLAGS = ['isActive'];
}
