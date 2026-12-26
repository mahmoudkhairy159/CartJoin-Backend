<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Requests;

use Illuminate\Support\Arr;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class ListCampaignsRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return Arr::only(parent::rules(), ['page', 'per_page']);
    }
}
