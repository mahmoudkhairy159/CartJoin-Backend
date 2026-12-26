<?php

declare(strict_types=1);

namespace Modules\Brand\App\Http\Requests\Vendor;

use Illuminate\Support\Str;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class ListBrandsRequest extends ListQueryRequest
{
    public function validationData(): array
    {
        $data = parent::validationData();
        if (is_string($data['search'] ?? null)) {
            $data['search'] = Str::limit(trim($data['search']), 150, '');
        }

        return $data;
    }
}
