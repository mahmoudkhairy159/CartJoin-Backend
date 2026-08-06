<?php

declare(strict_types=1);

namespace Modules\Dashboard\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class WidgetRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['period' => ['sometimes', 'string', 'in:today,7d,30d']];
    }
}
