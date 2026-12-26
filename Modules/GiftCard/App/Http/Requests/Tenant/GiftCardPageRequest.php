<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Requests\Tenant;

use Illuminate\Support\Arr;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class GiftCardPageRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return Arr::only(parent::rules(), ['page', 'per_page']);
    }
}
