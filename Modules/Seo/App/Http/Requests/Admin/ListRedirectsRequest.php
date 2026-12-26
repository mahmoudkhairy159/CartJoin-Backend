<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Requests\Admin;

use App\Support\ListDateRange;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class ListRedirectsRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...ListDateRange::rules(),
            ...$this->idRules('tenantId'),
            'type' => ['nullable', 'string'],
            'isActive' => ['nullable', 'in:1,0,true,false,yes,no,on,off'],
        ];
    }
}
