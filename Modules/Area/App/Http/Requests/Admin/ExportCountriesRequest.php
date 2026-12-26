<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Requests\Admin;

use Modules\BaseModule\App\Http\Requests\ExportFilterRequest;

final class ExportCountriesRequest extends ExportFilterRequest
{
    protected const IDS = ['currencyId'];
    protected const FLAGS = ['isActive'];
}
