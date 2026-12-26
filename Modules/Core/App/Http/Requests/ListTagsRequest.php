<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

/** Storefront and tenant tag lists always show active tags only. */
final class ListTagsRequest extends ListQueryRequest
{
    public function filters(): array
    {
        return [...parent::filters(), 'isActive' => 1];
    }
}
