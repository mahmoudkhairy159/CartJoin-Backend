<?php

declare(strict_types=1);

namespace Modules\Tax\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class ListTaxesRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return array_intersect_key(parent::rules(), ['page' => true, 'per_page' => true]);
    }
}
