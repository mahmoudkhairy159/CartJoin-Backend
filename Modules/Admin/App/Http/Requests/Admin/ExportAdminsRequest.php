<?php

declare(strict_types=1);

namespace Modules\Admin\App\Http\Requests\Admin;

use Modules\BaseModule\App\Http\Requests\ExportFilterRequest;

final class ExportAdminsRequest extends ExportFilterRequest
{
    protected const IDS = ['roleId'];
    protected const FLAGS = ['isActive', 'blocked'];
}
